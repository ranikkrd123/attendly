<?php

namespace App\Services;

use Carbon\Carbon;

class DatParserService
{
    /**
     * Parse an ESSL / eTimeTrackLite attendance .dat file.
     *
     * Expected line format (tab or space separated):
     *   MachineUserId    Y-m-d H:i:s    verifyType    workCode    sensor    reserved
     *
     * @return array{rows: array<int, array<string, mixed>>, invalid_lines: array<int, string>}
     */
    public function parse(string $contents): array
    {
        $rows = [];
        $invalid = [];

        $lines = preg_split('/\r\n|\r|\n/', $contents) ?: [];

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            if (! preg_match('/^(\S+)\s+(\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2})\s*(.*)$/', $line, $m)) {
                $invalid[] = $line;

                continue;
            }

            $machineUserId = $m[1];
            $datetime = $m[2];
            $rest = preg_split('/\s+/', trim($m[3])) ?: [];

            try {
                $punchAt = Carbon::createFromFormat('Y-m-d H:i:s', $datetime);
            } catch (\Throwable) {
                $invalid[] = $line;

                continue;
            }

            $rows[] = [
                'machine_user_id' => $machineUserId,
                'punch_datetime' => $punchAt->format('Y-m-d H:i:s'),
                'date' => $punchAt->format('Y-m-d'),
                'verify_type' => isset($rest[0]) && is_numeric($rest[0]) ? (int) $rest[0] : null,
                'work_code' => isset($rest[1]) && is_numeric($rest[1]) ? (int) $rest[1] : null,
                'device_sensor' => isset($rest[2]) && is_numeric($rest[2]) ? (int) $rest[2] : null,
            ];
        }

        return ['rows' => $rows, 'invalid_lines' => $invalid];
    }

    /**
     * Derive the device serial from a filename like "CGKK212260174_attlog.dat".
     */
    public function deviceSerialFromFilename(string $filename): ?string
    {
        $base = pathinfo($filename, PATHINFO_FILENAME);

        if (str_contains($base, '_')) {
            $serial = strtok($base, '_');

            return $serial !== false ? $serial : null;
        }

        return null;
    }
}
