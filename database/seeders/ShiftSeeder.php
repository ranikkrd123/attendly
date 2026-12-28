<?php

namespace Database\Seeders;

use App\Models\LeaveType;
use App\Models\Shift;
use Illuminate\Database\Seeder;

class ShiftSeeder extends Seeder
{
    public function run(): void
    {
        $shifts = [
            [
                'name' => 'Day Shift A',
                'code' => 'DAY_A',
                'start_time' => '10:30:00',
                'end_time' => '18:30:00',
                'grace_minutes' => 15,
                'weekend_off' => true,
            ],
            [
                'name' => 'Day Shift B',
                'code' => 'DAY_B',
                'start_time' => '11:00:00',
                'end_time' => '19:00:00',
                'grace_minutes' => 15,
                'weekend_off' => true,
            ],
            [
                'name' => 'Afternoon Shift',
                'code' => 'AFTERNOON',
                'start_time' => '14:00:00',
                'end_time' => '22:00:00',
                'grace_minutes' => 15,
                'weekend_off' => false,
            ],
        ];

        foreach ($shifts as $shift) {
            Shift::updateOrCreate(['code' => $shift['code']], $shift);
        }
    }
}
