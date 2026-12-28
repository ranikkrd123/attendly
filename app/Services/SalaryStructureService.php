<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\SalaryStructure;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Salary revisions. Older structures are kept so earlier months can still use them. */
class SalaryStructureService
{
    public function __construct(private readonly AuditService $audit) {}

    /** @param  array<string, mixed>  $data */
    public function create(Employee $employee, array $data): SalaryStructure
    {
        return DB::transaction(function () use ($employee, $data) {
            Employee::lockForUpdate()->findOrFail($employee->id);
            $this->assertAfterLockedPayroll($employee, $data['effective_from']);

            $employee->salaryStructures()->where('is_active', true)->update(['is_active' => false]);

            // A structure starting on or after this date is replaced, not history.
            $employee->salaryStructures()
                ->whereNull('superseded_at')
                ->where('effective_from', '>=', Carbon::parse($data['effective_from'])->format('Y-m-d'))
                ->update(['superseded_at' => now()]);

            $structure = $employee->salaryStructures()->create([...$this->fields($data), 'is_active' => true]);
            $this->saveComponents($structure, $data['components']);
            $this->audit->log('salary_structure.created', $structure, null, $this->snapshot($structure));

            return $structure->load('components');
        });
    }

    /** Correct a structure in place. Refused once a locked payroll has used it. */
    public function update(SalaryStructure $structure, array $data): SalaryStructure
    {
        return DB::transaction(function () use ($structure, $data) {
            $employee = Employee::lockForUpdate()->findOrFail($structure->employee_id);
            $this->assertNotUsedByLockedPayroll($structure);
            $this->assertAfterLockedPayroll($employee, $data['effective_from']);

            $before = $this->snapshot($structure);
            $structure->update($this->fields($data));
            $structure->components()->delete();
            $this->saveComponents($structure, $data['components']);
            $this->audit->log('salary_structure.updated', $structure, $before, $this->snapshot($structure));

            return $structure->load('components');
        });
    }

    public function delete(SalaryStructure $structure): void
    {
        DB::transaction(function () use ($structure) {
            Employee::lockForUpdate()->findOrFail($structure->employee_id);
            $this->assertNotUsedByLockedPayroll($structure);
            $this->audit->log('salary_structure.deleted', $structure, $this->snapshot($structure));
            $structure->delete();
        });
    }

    /**
     * The structure that applies to a payroll month: the one in force on the first day
     * worked in it. A raise dated later in the month starts with the next payroll, so it
     * can never reach days before its own date.
     *
     * @return array{structure: SalaryStructure|null, later_revision: SalaryStructure|null}
     */
    public function forPeriod(Employee $employee, CarbonInterface $start, CarbonInterface $end): array
    {
        $first = $employee->joining_date && $employee->joining_date->gt($start) ? $employee->joining_date : $start;

        /** @var Collection<int, SalaryStructure> $history */
        $history = $employee->salaryStructures()
            ->whereNull('superseded_at')
            ->where('effective_from', '<=', $end->format('Y-m-d'))
            ->with('components')
            ->orderBy('effective_from')
            ->orderBy('id')
            ->get();

        $inForce = $history->last(fn ($s) => $s->effective_from->format('Y-m-d') <= $first->format('Y-m-d'));
        $structure = $inForce ?? $history->first();
        $later = $history->last(fn ($s) => $structure && $s->id !== $structure->id
            && $s->effective_from->gt($structure->effective_from) && $s->effective_from->gt($first));

        return ['structure' => $structure, 'later_revision' => $later];
    }

    private function assertAfterLockedPayroll(Employee $employee, string $effectiveFrom): void
    {
        $last = $this->lockedRunsPaying($employee->id)->last();

        if ($last && Carbon::parse($effectiveFrom)->lte(Carbon::create($last->year, $last->month, 1)->endOfMonth())) {
            $label = Carbon::create($last->year, $last->month, 1)->format('F Y');

            throw ValidationException::withMessages([
                'effective_from' => ["Payroll up to {$label} is locked for this employee. Choose a later date, and pay any arrears as an adjustment."],
            ]);
        }
    }

    private function assertNotUsedByLockedPayroll(SalaryStructure $structure): void
    {
        $used = $this->lockedRunsPaying($structure->employee_id)->contains(
            fn ($run) => $structure->effective_from->lte(Carbon::create($run->year, $run->month, 1)->endOfMonth())
        );

        abort_if($used, 422, 'A locked payroll used this salary structure, so it cannot be changed. Save a revision with a later effective date instead.');
    }

    /** @return Collection<int, PayrollRun> oldest first */
    private function lockedRunsPaying(int $employeeId): Collection
    {
        return PayrollRun::where('status', 'locked')
            ->whereHas('payslips', fn ($q) => $q->where('employee_id', $employeeId))
            ->orderBy('year')
            ->orderBy('month')
            ->get();
    }

    /** @return array<string, mixed> */
    private function fields(array $data): array
    {
        return [
            'effective_from' => $data['effective_from'],
            'remarks' => $data['remarks'] ?? null,
            'pf_applicable' => $data['pf_applicable'],
            'esi_applicable' => $data['esi_applicable'],
            'pt_applicable' => $data['pt_applicable'],
            'tds_amount' => $data['tds_amount'],
        ];
    }

    private function saveComponents(SalaryStructure $structure, array $components): void
    {
        foreach (array_values($components) as $i => $component) {
            $structure->components()->create([
                'category' => $component['category'],
                'name' => $component['name'],
                'amount' => $component['amount'],
                'sort_order' => $i,
            ]);
        }
    }

    /** @return array<string, mixed> */
    private function snapshot(SalaryStructure $structure): array
    {
        $structure = $structure->fresh('components');

        return [
            'effective_from' => $structure->effective_from->format('Y-m-d'),
            'pf_applicable' => $structure->pf_applicable,
            'esi_applicable' => $structure->esi_applicable,
            'pt_applicable' => $structure->pt_applicable,
            'tds_amount' => (float) $structure->tds_amount,
            'components' => $structure->components
                ->map(fn ($c) => ['category' => $c->category, 'name' => $c->name, 'amount' => (float) $c->amount])
                ->all(),
        ];
    }
}
