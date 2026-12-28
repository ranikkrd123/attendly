<?php

namespace App\Services;

use App\Models\Employee;
use App\Support\BusinessTime;
use Carbon\CarbonInterface;

/**
 * The one place that decides what a day counts as. Used by the attendance sheet,
 * dashboard, reports, leave and payroll so they cannot disagree.
 */
class DayStatusService
{
    /**
     * @return string|null not_employed, a stored status, holiday, weekly_off, absent,
     *                     pending (today), or null for a future date
     */
    public function resolve(?string $recordStatus, CarbonInterface $date, Employee $employee, bool $isHoliday): ?string
    {
        if (! $employee->isEmployedOn($date)) {
            return 'not_employed';
        }

        if ($recordStatus) {
            return $recordStatus;
        }

        if ($isHoliday) {
            return 'holiday';
        }

        if ($this->isWeeklyOff($date, $employee)) {
            return 'weekly_off';
        }

        $today = BusinessTime::today();

        return match (true) {
            $date->lt($today) => 'absent',
            $date->isSameDay($today) => 'pending',
            default => null,
        };
    }

    public function isWeeklyOff(CarbonInterface $date, Employee $employee): bool
    {
        return $date->isWeekend() && (bool) $employee->shift?->weekend_off;
    }
}
