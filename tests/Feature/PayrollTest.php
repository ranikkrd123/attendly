<?php

namespace Tests\Feature;

use App\Models\AttendanceDaily;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\SalaryStructure;
use App\Models\User;
use App\Services\PayrollService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\HrmsTestCase;

class PayrollTest extends HrmsTestCase
{
    private Employee $e;

    private User $payroll;

    protected function setUp(): void
    {
        parent::setUp();
        $this->e = $this->employee();
        $this->payroll = $this->user('payroll_admin');
    }

    private function pay(int $month = 6, int $year = 2026): array
    {
        return app(PayrollService::class)->buildPayslipData($this->e->fresh(), $month, $year);
    }

    #[DataProvider('months')]
    public function test_full_attendance_pays_the_full_salary(int $month, int $year, int $days): void
    {
        $this->salary($this->e, 30000);
        $last = sprintf('%d-%02d-%02d', $year, $month, $days);
        $this->present($this->e, sprintf('%d-%02d-01', $year, $month), $last);
        $this->at(date('Y-m-d', strtotime("$last +2 days")).' 10:00');

        $pay = $this->pay($month, $year);
        $this->assertEquals([$days, $days, 0, 30000.0], [$pay['days_in_month'], $pay['payable_days'], $pay['lop_days'], $pay['net_pay']]);

        // One absence costs exactly one calendar day, also on the last day of the month.
        $lastWorkingDay = AttendanceDaily::orderByDesc('attendance_date')->first();
        $lastWorkingDay->delete();
        $pay = $this->pay($month, $year);
        $this->assertEquals([1, round(30000 - 30000 / $days, 2)], [$pay['lop_days'], $pay['net_pay']]);
    }

    public static function months(): iterable
    {
        yield '28 days' => [2, 2026, 28];
        yield '29 days' => [2, 2028, 29];
        yield '30 days' => [6, 2026, 30];
        yield '31 days' => [7, 2026, 31];
    }

    public function test_someone_who_joined_mid_month_is_paid_from_the_joining_date(): void
    {
        $this->e->update(['joining_date' => '2026-06-15']);
        $this->salary($this->e, 30000, '2026-06-15');
        $this->present($this->e, '2026-06-15', '2026-06-30');

        $pay = $this->pay();
        $this->assertEquals([14, 16, 0, 16000.0], [$pay['not_employed_days'], $pay['payable_days'], $pay['lop_days'], $pay['net_pay']]);
    }

    public function test_someone_who_left_is_paid_up_to_the_exit_date(): void
    {
        $this->salary($this->e, 30000);
        $this->present($this->e, '2026-06-01', '2026-06-10');
        $this->e->update(['status' => 'inactive', 'exit_date' => '2026-06-10']);

        $run = app(PayrollService::class)->generateRun(6, 2026, null)['run'];
        $this->assertEquals(10000.0, $run->payslips()->first()->net_pay);
        $this->assertSame(0, app(PayrollService::class)->generateRun(7, 2026, null)['generated']);
    }

    public function test_holidays_are_paid_and_a_month_without_attendance_pays_nothing(): void
    {
        $this->salary($this->e, 31000);
        $this->e->shift->update(['weekend_off' => false]);
        $this->at('2026-08-02 10:00');
        $this->assertEquals(0.0, $this->pay(7)['net_pay']);

        Holiday::create(['name' => 'Last day', 'date' => '2026-07-31', 'type' => 'national']);
        $this->assertEquals([1, 1000.0], [$this->pay(7)['holiday_days'], $this->pay(7)['net_pay']]);
    }

    public function test_deductions_and_adjustments(): void
    {
        $s = $this->salary($this->e, 30000, extra: ['tds_amount' => 500]);
        $s->components()->create(['category' => 'deduction', 'name' => 'Loan', 'amount' => 1000, 'sort_order' => 1]);
        $this->present($this->e, '2026-06-01', '2026-06-29');
        $add = fn ($category, $amount) => $this->as($this->payroll)->postJson('/api/payroll/adjustments', ['employee_id' => $this->e->id, 'month' => 6, 'year' => 2026, 'category' => $category, 'name' => 'Adj', 'amount' => $amount])->assertCreated();
        $add('earning', 2000);
        $add('deduction', 300);

        // 30000 + 2000 - one absent day (1000) - 1000 - 500 - 300
        $this->assertEquals(29200.0, $this->pay()['net_pay']);
    }

    public function test_payroll_cannot_be_locked_early_or_when_out_of_date(): void
    {
        $this->salary($this->e);
        $this->present($this->e, '2026-06-01', '2026-06-30');
        $generate = fn () => $this->as($this->payroll)->postJson('/api/payroll/runs', ['month' => 6, 'year' => 2026])->assertSuccessful();
        $lock = fn () => $this->as($this->payroll)->postJson('/api/payroll/runs/'.PayrollRun::first()->id.'/lock');

        $this->at('2026-06-30 23:30');
        $generate();
        $lock()->assertUnprocessable();

        // 00:30 IST on 1 July is still 30 June in UTC: the company date decides.
        $this->at('2026-07-01 00:30');
        $lock()->assertUnprocessable();
        $generate();
        AttendanceDaily::where('attendance_date', '2026-06-30')->update(['status' => 'absent']);
        $lock()->assertUnprocessable();
        $generate();
        $lock()->assertOk();
        $lock()->assertUnprocessable();

        $this->assertSame('locked', PayrollRun::first()->status);
        $this->assertSame(1, AuditLog::where('action', 'payroll.locked')->count());
        $this->as($this->payroll)->postJson('/api/payroll/runs', ['month' => 6, 'year' => 2026])->assertUnprocessable();
        $this->as($this->payroll)->deleteJson('/api/payroll/runs/'.PayrollRun::first()->id)->assertUnprocessable();
    }

    public function test_locking_needs_a_joining_date_and_a_shift(): void
    {
        $this->salary($this->e);
        $this->present($this->e, '2026-06-01', '2026-06-30');

        foreach (['joining_date' => 'Joining date', 'shift_id' => 'Shift'] as $field => $label) {
            $value = $this->e->fresh()->{$field};
            $this->e->update([$field => null]);
            $run = app(PayrollService::class)->generateRun(6, 2026, null);
            $this->assertNotEmpty($run['warnings']);
            $reply = $this->as($this->payroll)->postJson("/api/payroll/runs/{$run['run']->id}/lock")->assertUnprocessable();
            $this->assertStringContainsString($label, $reply->json('message'));
            $this->e->update([$field => $value]);
        }
    }

    public function test_a_salary_revision_never_changes_earlier_months(): void
    {
        $this->salary($this->e, 30000);
        $this->present($this->e, '2026-06-01', '2026-06-30');
        $url = "/api/salary-structures/employee/{$this->e->id}";
        $this->as($this->payroll)->postJson($url, $this->salaryPayload(50000, '2026-07-01'))->assertSuccessful();

        $this->assertEquals([30000.0, 50000.0], [$this->pay(6)['gross_earnings'], $this->pay(7)['gross_earnings']]);

        // A raise from the middle of a month starts with the next payroll.
        $this->as($this->payroll)->postJson($url, $this->salaryPayload(60000, '2026-08-15'))->assertSuccessful();
        $this->assertEquals([50000.0, 60000.0], [$this->pay(8)['gross_earnings'], $this->pay(9)['gross_earnings']]);
        $this->assertSame(2, AuditLog::where('action', 'salary_structure.created')->count());
    }

    public function test_salary_used_by_locked_payroll_cannot_change(): void
    {
        $structure = $this->salary($this->e, 30000);
        $this->present($this->e, '2026-06-01', '2026-06-30');
        $this->lockedPayroll(6, 2026);
        $snapshot = Payslip::first()->getAttributes();

        $this->as($this->payroll)->putJson("/api/salary-structures/{$structure->id}", $this->salaryPayload(99000, '2026-07-01'))->assertUnprocessable();
        $this->as($this->payroll)->deleteJson("/api/salary-structures/{$structure->id}")->assertUnprocessable();
        $this->as($this->payroll)->postJson("/api/salary-structures/employee/{$this->e->id}", $this->salaryPayload(99000, '2026-06-15'))->assertUnprocessable();
        $this->as($this->payroll)->postJson("/api/salary-structures/employee/{$this->e->id}", $this->salaryPayload(99000, '2026-07-01'))->assertSuccessful();

        $this->assertSame($snapshot, Payslip::first()->getAttributes());
        $this->assertSame(2, SalaryStructure::count());
        $this->assertEquals(30000, $structure->components()->sum('amount'));
    }

    public function test_adjustments_and_bank_advice_follow_the_lock(): void
    {
        $this->salary($this->e);
        $this->present($this->e, '2026-06-01', '2026-06-30');
        $run = app(PayrollService::class)->generateRun(6, 2026, null)['run'];
        $advice = "/api/payroll/runs/{$run->id}/bank-advice";
        $this->as($this->payroll)->getJson($advice)->assertUnprocessable();

        $this->lockedPayroll(6, 2026);
        $this->as($this->payroll)->get($advice)->assertOk();
        $this->as($this->payroll)->postJson('/api/payroll/adjustments', ['employee_id' => $this->e->id, 'month' => 6, 'year' => 2026, 'category' => 'earning', 'name' => 'Late', 'amount' => 5])->assertUnprocessable();
    }

    public function test_the_payslip_pdf_opens_for_a_mid_month_joiner(): void
    {
        $this->e->update(['joining_date' => '2026-06-15']);
        $this->salary($this->e, 30000, '2026-06-15');
        $this->present($this->e, '2026-06-15', '2026-06-30');
        $this->lockedPayroll(6, 2026);

        $pdf = $this->as($this->e->user)->get('/api/payslips/'.Payslip::first()->id.'/pdf')->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $html = view('payslip', ['payslip' => Payslip::with('employee.department', 'employee.designation')->first(), 'company' => 'Test Co', 'monthLabel' => 'June 2026'])->render();
        $this->assertStringContainsString('14 day/s', $html);
    }

    public function test_the_payroll_report_counts_every_deduction_once(): void
    {
        // Joined on 11 June (10 days not employed), absent all month, with structure,
        // statutory and one-off deductions, so every kind of deduction is present.
        $new = $this->employee('NEW', ['joining_date' => '2026-06-11']);
        $structure = $this->salary($new, 30000, '2026-06-01', ['pf_applicable' => true, 'pt_applicable' => true]);
        $structure->components()->create(['category' => 'deduction', 'name' => 'Loan', 'amount' => 500, 'sort_order' => 1]);
        $this->present($new, '2026-06-11', '2026-06-28'); // absent 29 and 30 June
        $this->as($this->payroll)->postJson('/api/payroll/adjustments', ['employee_id' => $new->id, 'month' => 6, 'year' => 2026, 'category' => 'deduction', 'name' => 'Fine', 'amount' => 300])->assertCreated();
        $this->present($this->e, '2026-06-01', '2026-06-30');

        $run = $this->lockedPayroll(6, 2026);
        $rows = fn () => \DB::table('payslips')->orderBy('id')->get()->toJson().\DB::table('payroll_runs')->get()->toJson();
        $stored = $rows();
        $slip = $run->payslips()->where('employee_id', $new->id)->firstOrFail();

        // PF 1,800 + professional tax 200 + loan 500 + fine 300.
        $this->assertEquals(2800, $slip->fixed_deductions);
        $this->assertEquals(2000, $slip->statutory_total);
        $this->assertEquals(300, $slip->other_deductions);
        $this->assertEquals(10000, $slip->not_employed_amount);
        $this->assertEquals(2000, $slip->lop_amount);
        $this->assertEquals(15200, $slip->net_pay);

        $report = $this->as($this->payroll)->getJson('/api/reports/payroll?month=6&year=2026')->assertOk()->json();
        $row = collect($report['per_employee'])->firstWhere('employee_code', 'NEW');
        $this->assertEquals(2800, $row['deductions']);
        $this->assertEquals($row['net'], $row['gross'] - $row['lop'] - $row['not_employed'] - $row['deductions']);

        $summary = $report['summary'];
        $this->assertEquals(14800, $summary['total_deductions']);
        $this->assertEquals($summary['total_net'], $summary['total_gross'] - $summary['total_deductions']);
        $this->assertEquals(
            ['LOP' => 2000, 'Not Employed' => 10000, 'Fixed Deductions' => 500, 'Statutory' => 2000, 'Other Deductions' => 300],
            array_column($report['deduction_breakdown'], 'amount', 'label'),
        );
        foreach ($report['by_department'] as $department) {
            $this->assertEquals($department['net'], $department['gross'] - $department['deductions']);
        }

        \Maatwebsite\Excel\Facades\Excel::fake();
        $this->as($this->payroll)->get('/api/reports/payroll/export?month=6&year=2026')->assertOk();
        \Maatwebsite\Excel\Facades\Excel::assertDownloaded('payroll-report-2026-06.xlsx', function ($export) {
            $line = array_combine($export->headings(), collect($export->array())->first(fn ($r) => $r[0] === 'NEW'));

            return [$line['LOP'], $line['Not Employed'], $line['Deductions'], $line['Net Pay']] == [2000, 10000, 2800, 15200];
        });
        $this->as($this->payroll)->get('/api/reports/payroll/pdf?month=6&year=2026')->assertOk();

        // Reading a locked month never changes what was stored.
        $this->assertSame($stored, $rows());
    }

    public function test_demo_payroll_is_kept_unchanged_but_never_reported_or_paid(): void
    {
        $this->salary($this->e);
        $this->present($this->e, '2026-06-01', '2026-06-30');
        $run = $this->lockedPayroll(6, 2026);
        $slip = $run->payslips()->firstOrFail();
        $rows = fn () => \DB::table('payslips')->orderBy('id')->get()->toJson().\DB::table('payroll_runs')->get()->toJson();
        $stored = $rows();
        $report = fn ($suffix = '') => $this->as($this->payroll)->getJson("/api/reports/payroll{$suffix}?month=6&year=2026");
        $mine = fn () => $this->as($this->e->user)->getJson('/api/payslips/my')->assertOk()->json('data');
        $this->assertCount(1, $mine());

        $this->artisan('hrms:classify-payroll 2026 6 demo')->assertFailed(); // no reason given
        $this->artisan('hrms:classify-payroll 2026 6 wrong --reason=x')->assertFailed();
        $this->artisan('hrms:classify-payroll 2026 6 demo --reason="Owner confirmed"')->assertSuccessful();
        $this->artisan('hrms:classify-payroll 2026 6 demo --reason="Again"')->assertSuccessful();
        $this->assertSame(1, AuditLog::where('action', 'payroll.classified')->count());

        $report()->assertOk()->assertJson(['has_run' => false, 'is_demo' => true, 'per_employee' => []]);
        $report('/export')->assertNotFound();
        $report('/pdf')->assertNotFound();
        $this->as($this->payroll)->getJson("/api/payroll/runs/{$run->id}/bank-advice")->assertUnprocessable();
        $this->assertCount(0, $mine());

        // Still open to payroll staff, clearly marked.
        $this->as($this->payroll)->getJson('/api/payroll/runs')->assertJsonPath('data.0.classification.label', 'demo');
        $this->as($this->payroll)->getJson("/api/payslips/{$slip->id}")->assertJsonPath('data.payroll_run.classification.label', 'demo');
        $html = view('payslip', ['payslip' => $slip->fresh(['employee', 'payrollRun']), 'company' => 'Test Co', 'monthLabel' => 'June 2026'])->render();
        $this->assertStringContainsString('NOT A REAL PAYSLIP', $html);
        $this->assertSame($stored, $rows());

        // Reversible: the newest label applies and both stay on record.
        $this->artisan('hrms:classify-payroll 2026 6 live --reason="Corrected"')->assertSuccessful();
        $report()->assertJsonPath('has_run', true);
        $this->assertCount(1, $mine());
        $this->assertSame(2, \DB::table('payroll_classifications')->count());
        $this->assertSame($stored, $rows());
    }

    public function test_an_unverified_draft_cannot_be_changed_until_confirmed(): void
    {
        $this->salary($this->e);
        $this->present($this->e, '2026-06-01', '2026-06-30');
        $generate = fn () => $this->as($this->payroll)->postJson('/api/payroll/runs', ['month' => 6, 'year' => 2026]);
        $generate()->assertCreated();
        $run = PayrollRun::firstOrFail();
        $this->artisan('hrms:classify-payroll 2026 6 unverified --reason="Salaries not confirmed"')->assertSuccessful();
        $stored = \DB::table('payslips')->get()->toJson().\DB::table('payroll_runs')->get()->toJson();

        $generate()->assertUnprocessable();
        $this->as($this->payroll)->postJson("/api/payroll/runs/{$run->id}/lock")->assertUnprocessable();
        $this->as($this->payroll)->deleteJson("/api/payroll/runs/{$run->id}")->assertUnprocessable();
        $this->assertSame($stored, \DB::table('payslips')->get()->toJson().\DB::table('payroll_runs')->get()->toJson());

        $this->artisan('hrms:classify-payroll 2026 6 live --reason="Confirmed by HR"')->assertSuccessful();
        $generate()->assertCreated();
        $this->as($this->payroll)->postJson("/api/payroll/runs/{$run->id}/lock")->assertOk();
    }
}
