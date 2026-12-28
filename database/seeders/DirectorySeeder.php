<?php

namespace Database\Seeders;

use App\Models\Employee;
use Illuminate\Database\Seeder;

class DirectorySeeder extends Seeder
{
    public function run(): void
    {
        $employees = Employee::where('status', 'active')
            ->with('designation:id,name')
            ->orderBy('joining_date')
            ->get();

        if ($employees->count() < 2) {
            return;
        }

        if ($employees->whereNotNull('manager_id')->isNotEmpty()) {
            return;
        }

        $byDepartment = $employees->groupBy('department_id');

        foreach ($byDepartment as $group) {
            $head = $group->sortBy('joining_date')->first();
            $head->update(['manager_id' => null]);

            $group->where('id', '!=', $head->id)->each(function (Employee $employee) use ($head) {
                $employee->update(['manager_id' => $head->id]);
            });
        }

        $heads = Employee::where('status', 'active')
            ->whereNull('manager_id')
            ->orderBy('joining_date')
            ->get();

        if ($heads->count() <= 1) {
            return;
        }

        $ceo = $heads->first();
        $heads->where('id', '!=', $ceo->id)->each(function (Employee $head) use ($ceo) {
            $head->update(['manager_id' => $ceo->id]);
        });
    }
}
