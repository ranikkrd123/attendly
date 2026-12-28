<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class AttendanceSheetExport implements FromArray, WithHeadings, WithTitle, ShouldAutoSize
{
    private const STATUS_CODES = [
        'present' => 'P',
        'absent' => 'A',
        'leave' => 'L',
        'half_day' => 'HD',
        'holiday' => 'H',
        'weekly_off' => 'WO',
        'wfh' => 'WFH',
        'pending' => '',
        // Before joining or after exit.
        'not_employed' => '-',
    ];

    public function __construct(
        private readonly array $grid,
    ) {}

    public function array(): array
    {
        $days = $this->grid['days_in_month'];
        $rows = [];

        foreach ($this->grid['employees'] as $emp) {
            $row = [
                $emp['employee_code'],
                $emp['name'],
                $emp['department'] ?? '',
                $emp['shift'] ?? '',
            ];

            for ($d = 1; $d <= $days; $d++) {
                $status = $emp['days'][$d]['status'] ?? null;
                $row[] = $status ? (self::STATUS_CODES[$status] ?? '') : '';
            }

            $row[] = $emp['summary']['present'];
            $row[] = $emp['summary']['absent'];
            $row[] = $emp['summary']['leave'] + $emp['summary']['half_day'];
            $row[] = $emp['summary']['weekly_off'];

            $rows[] = $row;
        }

        return $rows;
    }

    public function headings(): array
    {
        $days = $this->grid['days_in_month'];
        $heading = ['Code', 'Name', 'Department', 'Shift'];

        for ($d = 1; $d <= $days; $d++) {
            $heading[] = (string) $d;
        }

        $heading[] = 'Present';
        $heading[] = 'Absent';
        $heading[] = 'Leave';
        $heading[] = 'Week Off';

        return $heading;
    }

    public function title(): string
    {
        return "Attendance {$this->grid['month']}-{$this->grid['year']}";
    }
}
