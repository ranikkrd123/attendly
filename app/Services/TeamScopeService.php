<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\User;

/** Which employees' records a user may see. */
class TeamScopeService
{
    /**
     * @return list<int>|null null means everyone (admin-level roles). Anyone else gets
     *                        the people who report to them, directly or further down.
     */
    public function employeeIds(User $user): ?array
    {
        if ($user->isAdmin()) {
            return null;
        }

        $self = Employee::where('user_id', $user->id)->value('id');

        if (! $self) {
            return [];
        }

        $byManager = Employee::whereNotNull('manager_id')->get(['id', 'manager_id'])->groupBy('manager_id');
        $team = [];
        $queue = [$self];

        while ($queue !== []) {
            foreach ($byManager->get(array_shift($queue)) ?? [] as $report) {
                if ($report->id !== $self && ! isset($team[$report->id])) {
                    $team[$report->id] = true;
                    $queue[] = $report->id;
                }
            }
        }

        return array_keys($team);
    }

    public function assertCanSee(User $user, int $employeeId): void
    {
        $ids = $this->employeeIds($user);

        abort_unless($ids === null || in_array($employeeId, $ids, true), 403, 'This employee is not in your team.');
    }
}
