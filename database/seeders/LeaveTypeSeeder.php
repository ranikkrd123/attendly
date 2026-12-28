<?php

namespace Database\Seeders;

use App\Models\LeaveType;
use Illuminate\Database\Seeder;

class LeaveTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['name' => 'Casual Leave', 'code' => 'CL', 'default_days' => 12, 'is_paid' => true],
            ['name' => 'Sick Leave', 'code' => 'SL', 'default_days' => 12, 'is_paid' => true],
            ['name' => 'Earned Leave', 'code' => 'EL', 'default_days' => 15, 'is_paid' => true],
            ['name' => 'Unpaid Leave', 'code' => 'UL', 'default_days' => 0, 'is_paid' => false],
        ];

        foreach ($types as $type) {
            LeaveType::updateOrCreate(['code' => $type['code']], $type);
        }
    }
}
