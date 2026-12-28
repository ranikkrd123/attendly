<?php

namespace App\Imports;

use App\Models\Holiday;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class HolidaysImport implements ToCollection, WithHeadingRow
{
    /** @param  array<string, true>  $lockedMonths  Months ('Y-m') whose payroll is locked */
    public function __construct(private readonly array $lockedMonths = []) {}

    public int $imported = 0;

    public int $skipped = 0;

    public function collection(Collection $rows): void
    {
        foreach ($rows as $row) {
            $name = $row['name'] ?? $row['holiday'] ?? null;
            $rawDate = $row['date'] ?? null;

            if (! $name || ! $rawDate) {
                $this->skipped++;

                continue;
            }

            $date = $this->parseDate($rawDate);

            if (! $date || isset($this->lockedMonths[substr($date, 0, 7)])) {
                $this->skipped++;

                continue;
            }

            Holiday::updateOrCreate(
                ['date' => $date, 'name' => $name],
                [
                    'is_optional' => filter_var($row['is_optional'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'description' => $row['description'] ?? null,
                ]
            );

            $this->imported++;
        }
    }

    private function parseDate(mixed $value): ?string
    {
        if (is_numeric($value)) {
            try {
                return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
            } catch (\Throwable) {
                return null;
            }
        }

        foreach (['Y-m-d', 'd-m-Y', 'd/m/Y', 'm/d/Y', 'd-M-Y', 'j M Y'] as $format) {
            try {
                return Carbon::createFromFormat($format, trim((string) $value))->format('Y-m-d');
            } catch (\Throwable) {
                continue;
            }
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }
}
