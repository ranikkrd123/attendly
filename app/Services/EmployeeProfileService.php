<?php

namespace App\Services;

use App\Mail\EmployeeProfileCompletedMail;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class EmployeeProfileService
{
    /** @return list<string> */
    public function documentSlotKeys(): array
    {
        return array_keys(config('employee_profile.document_slots', []));
    }

    public function isOnboardingCategory(string $category): bool
    {
        return in_array($category, $this->documentSlotKeys(), true);
    }

    /** @return array<string, mixed> */
    public function calculate(Employee $employee): array
    {
        if (! $employee->relationLoaded('documents')) {
            $employee->load('documents');
        }

        $docsByCategory = $employee->documents
            ->whereIn('category', $this->documentSlotKeys())
            ->keyBy('category');

        $items = [];
        $completed = 0;

        foreach (config('employee_profile.contact_fields', []) as $field => $meta) {
            $value = $employee->{$field};
            $done = filled($value);
            if ($done) {
                $completed++;
            }
            $items[] = [
                'key' => $field,
                'label' => $meta['label'],
                'group' => 'contact',
                'complete' => $done,
                'hr_managed' => $meta['hr_managed'] ?? false,
                'value' => $field === 'email' ? $value : null,
            ];
        }

        foreach (config('employee_profile.document_slots', []) as $category => $label) {
            $doc = $docsByCategory->get($category);
            $done = $doc !== null;
            if ($done) {
                $completed++;
            }
            $items[] = [
                'key' => $category,
                'label' => $label,
                'group' => 'document',
                'complete' => $done,
                'document' => $doc ? [
                    'id' => $doc->id,
                    'original_name' => $doc->original_name,
                    'human_size' => $doc->humanSize(),
                    'uploaded_at' => $doc->created_at?->toIso8601String(),
                    'is_image' => str_starts_with($doc->mime_type ?? '', 'image/'),
                ] : null,
            ];
        }

        $total = count($items);
        $percent = $total > 0 ? (int) round(($completed / $total) * 100) : 0;

        return [
            'percent' => $percent,
            'is_complete' => $percent >= 100,
            'completed_count' => $completed,
            'total_count' => $total,
            'missing_count' => $total - $completed,
            'items' => $items,
            'contact' => [
                'email' => $employee->email,
                'phone' => $employee->phone,
                'whatsapp_phone' => $employee->whatsapp_phone,
            ],
            'employee' => [
                'id' => $employee->id,
                'employee_code' => $employee->employee_code,
                'name' => $employee->full_name,
                'department' => $employee->department?->name,
                'designation' => $employee->designation?->name,
                'joining_date' => $employee->joining_date?->format('Y-m-d'),
            ],
            'profile_completed_at' => $employee->profile_completed_at?->toIso8601String(),
        ];
    }

    public function syncCompletionTimestamps(Employee $employee, array $profile): void
    {
        if ($profile['is_complete'] && ! $employee->profile_completed_at) {
            $employee->forceFill(['profile_completed_at' => now()])->save();
        } elseif (! $profile['is_complete'] && $employee->profile_completed_at) {
            $employee->forceFill(['profile_completed_at' => null])->save();
        }
    }

    /** @return array<string, mixed> */
    public function buildProfile(Employee $employee, bool $persist = true): array
    {
        $employee->loadMissing(['documents', 'department', 'designation']);
        $profile = $this->calculate($employee);

        if ($persist) {
            $this->syncCompletionTimestamps($employee, $profile);
            $profile['profile_completed_at'] = $employee->fresh()->profile_completed_at?->toIso8601String();
        }

        return $profile;
    }

    /** Lightweight summary for lists. */
    public function summary(Employee $employee): array
    {
        $profile = $this->calculate($employee);

        return [
            'percent' => $profile['percent'],
            'is_complete' => $profile['is_complete'],
            'missing_count' => $profile['missing_count'],
        ];
    }

    public function canApplyLeave(Employee $employee): bool
    {
        if (! config('employee_profile.block_leave_until_complete', true)) {
            return true;
        }

        return $this->summary($employee)['is_complete'];
    }

    /** @return array<string, mixed> */
    public function leaveEligibility(Employee $employee): array
    {
        $summary = $this->summary($employee);
        $blocked = config('employee_profile.block_leave_until_complete', true) && ! $summary['is_complete'];

        return [
            'percent' => $summary['percent'],
            'is_complete' => $summary['is_complete'],
            'missing_count' => $summary['missing_count'],
            'can_apply_leave' => ! $blocked,
            'leave_blocked' => $blocked,
            'leave_blocked_message' => $blocked
                ? "Complete your employee profile (100%) before applying for leave. {$summary['missing_count']} item(s) pending."
                : null,
        ];
    }

    /** Notify employee, admins, and HR when profile first reaches 100%. */
    public function notifyProfileCompleted(Employee $employee, array $profile, NotificationService $notifications): void
    {
        if ($employee->user_id) {
            $notifications->notify(
                $employee->user_id,
                'Profile 100% complete',
                'Great job! Your employee profile and legal documents are fully submitted.',
                '/my-profile',
                'success',
            );
        }

        $name = $employee->full_name;
        $notifications->notifyAdmins(
            'Employee profile completed',
            "{$name} ({$employee->employee_code}) completed onboarding at 100%.",
            '/employees',
            'profile',
            'employees.view',
        );

        $recipients = collect(explode(',', (string) config('employee_profile.hr_notification_email')))
            ->map(fn ($email) => trim($email))
            ->filter(fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL))
            ->values()
            ->all();

        if ($recipients === []) {
            return;
        }

        try {
            Mail::to($recipients)->send(new EmployeeProfileCompletedMail($employee, $profile));
        } catch (\Throwable $e) {
            Log::warning('Failed to send profile completion email to HR.', [
                'employee_id' => $employee->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function syncDocumentSlot(
        Employee $employee,
        string $category,
        string $originalName,
        string $storedPath,
        ?string $mimeType,
        int $size,
        ?int $uploadedBy,
    ): EmployeeDocument {
        $existing = EmployeeDocument::where('employee_id', $employee->id)
            ->where('category', $category)
            ->first();

        if ($existing) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($existing->stored_path);
            $existing->update([
                'title' => config("employee_profile.document_slots.{$category}", $category),
                'original_name' => $originalName,
                'stored_path' => $storedPath,
                'mime_type' => $mimeType,
                'size' => $size,
                'uploaded_by' => $uploadedBy,
                'visible_to_employee' => true,
            ]);

            return $existing->fresh();
        }

        return EmployeeDocument::create([
            'employee_id' => $employee->id,
            'title' => config("employee_profile.document_slots.{$category}", $category),
            'category' => $category,
            'original_name' => $originalName,
            'stored_path' => $storedPath,
            'mime_type' => $mimeType,
            'size' => $size,
            'uploaded_by' => $uploadedBy,
            'visible_to_employee' => true,
        ]);
    }

    /** Send at most one incomplete-profile reminder per 24 hours. */
    public function maybeRemindIncompleteProfile(Employee $employee, NotificationService $notifications): void
    {
        $profile = $this->calculate($employee);

        if ($profile['is_complete'] || ! $employee->user_id) {
            return;
        }

        if ($employee->profile_reminder_sent_at?->gt(now()->subDay())) {
            return;
        }

        $recent = Notification::where('user_id', $employee->user_id)
            ->where('type', 'profile')
            ->where('created_at', '>=', now()->subDay())
            ->exists();

        if ($recent) {
            return;
        }

        $missing = collect($profile['items'])->where('complete', false)->pluck('label')->take(3)->implode(', ');
        $more = $profile['missing_count'] > 3 ? ' and more' : '';

        $notifications->notify(
            $employee->user_id,
            'Complete your profile (100%)',
            "Your profile is {$profile['percent']}% complete. Pending: {$missing}{$more}.",
            '/my-profile',
            'profile',
        );

        $employee->forceFill(['profile_reminder_sent_at' => now()])->save();
    }

    /** @param  Collection<int, Employee>  $employees */
    public function attachSummaries(Collection $employees): Collection
    {
        return $employees->map(function (Employee $employee) {
            $summary = $this->summary($employee);
            $employee->setAttribute('profile_completion_percent', $summary['percent']);
            $employee->setAttribute('profile_is_complete', $summary['is_complete']);

            return $employee;
        });
    }
}
