<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class AuditService
{
    private const SECRET_KEYS = ['password', 'remember_token', 'smtp_password', 'token'];

    private const MASKED_KEYS = ['bank_account_no'];

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public function log(
        string $action,
        ?Model $subject = null,
        ?array $old = null,
        ?array $new = null,
        ?string $reason = null,
        ?User $actor = null,
        ?int $employeeId = null,
    ): AuditLog {
        $actor ??= Auth::user();

        return AuditLog::create([
            'actor_id' => $actor?->id,
            'actor_name' => $actor?->name,
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'employee_id' => $employeeId ?? ($subject instanceof Employee ? $subject->id : $subject?->getAttribute('employee_id')),
            'old_values' => $this->clean($old),
            'new_values' => $this->clean($new),
            'reason' => $reason === null ? null : Str::limit($reason, 497),
            'ip_address' => request()?->ip(),
            'user_agent' => Str::limit((string) request()?->userAgent(), 252) ?: null,
        ]);
    }

    /** Record only what changed in a model that has just been saved. */
    public function logChanges(string $action, Model $model, array $before, ?string $reason = null): ?AuditLog
    {
        $after = $model->fresh()?->attributesToArray() ?? [];
        $old = [];
        $new = [];

        foreach ($after as $key => $value) {
            if (in_array($key, ['updated_at', 'created_at'], true) || ($before[$key] ?? null) === $value) {
                continue;
            }

            $old[$key] = $before[$key] ?? null;
            $new[$key] = $value;
        }

        return $new === [] ? null : $this->log($action, $model, $old, $new, $reason);
    }

    private function clean(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        foreach ($values as $key => $value) {
            if (in_array($key, self::SECRET_KEYS, true)) {
                $values[$key] = $value ? '[hidden]' : null;
            } elseif (in_array($key, self::MASKED_KEYS, true) && $value) {
                $values[$key] = str_repeat('•', 4).substr((string) $value, -4);
            }
        }

        return $values;
    }
}
