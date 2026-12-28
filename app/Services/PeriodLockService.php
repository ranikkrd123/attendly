<?php

namespace App\Services;

use App\Models\PayrollRun;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/** Stops anything that feeds payroll from changing once that month's payroll is locked. */
class PeriodLockService
{
    public function isLocked(int $month, int $year): bool
    {
        return PayrollRun::where('month', $month)->where('year', $year)->where('status', 'locked')->exists();
    }

    /** Like isLocked(), but waits for a payroll lock running at the same moment. Call inside a transaction. */
    public function isLockedNow(CarbonInterface $date): bool
    {
        return (bool) PayrollRun::where('month', $date->month)->where('year', $date->year)->sharedLock()->first()?->isLocked();
    }

    /** @return array<string, true> locked months keyed as 'Y-m' */
    public function lockedMonths(): array
    {
        return PayrollRun::where('status', 'locked')->get(['month', 'year'])
            ->mapWithKeys(fn ($r) => [sprintf('%04d-%02d', $r->year, $r->month) => true])
            ->all();
    }

    /**
     * Call inside a transaction: the shared lock makes a payroll lock running at the
     * same moment wait, or makes this wait and then see the locked month.
     *
     * @param  iterable<CarbonInterface|string>  $dates
     */
    public function assertOpen(iterable $dates): void
    {
        $months = [];

        foreach ($dates as $date) {
            $date = Carbon::parse($date);
            $months[$date->format('Y-m')] = [$date->month, $date->year];
        }

        foreach ($months as [$month, $year]) {
            $run = PayrollRun::where('month', $month)->where('year', $year)->sharedLock()->first();

            if ($run?->isLocked()) {
                $label = Carbon::create($year, $month, 1)->format('F Y');

                abort(422, "Payroll for {$label} is locked, so attendance, leave and holidays in that month cannot change. Use a payroll adjustment in an open month instead.");
            }
        }
    }

    public function assertRangeOpen(CarbonInterface|string $from, CarbonInterface|string $to): void
    {
        $from = Carbon::parse($from)->startOfMonth();
        $to = Carbon::parse($to);
        $dates = [];

        for ($month = $from->copy(); $month->lte($to); $month->addMonth()) {
            $dates[] = $month->copy();
        }

        $this->assertOpen($dates);
    }
}
