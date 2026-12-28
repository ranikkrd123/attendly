<?php

namespace App\Models;

use App\Support\BusinessTime;
use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeDocument extends Model
{
    protected $fillable = [
        'employee_id',
        'title',
        'category',
        'description',
        'original_name',
        'stored_path',
        'mime_type',
        'size',
        'expiry_date',
        'visible_to_employee',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'expiry_date' => DateOnly::class,
            'visible_to_employee' => 'boolean',
            'size' => 'integer',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function isExpired(): bool
    {
        return $this->expiry_date && $this->expiry_date->lt(BusinessTime::today());
    }

    public function isExpiringSoon(int $days = 30): bool
    {
        if (! $this->expiry_date || $this->isExpired()) {
            return false;
        }

        return $this->expiry_date->lte(BusinessTime::today()->addDays($days)->startOfDay());
    }

    public function humanSize(): string
    {
        $bytes = (int) $this->size;

        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1).' MB';
        }

        if ($bytes >= 1024) {
            return round($bytes / 1024, 1).' KB';
        }

        return $bytes.' B';
    }

    public function toListArray(): array
    {
        return [
            'id' => $this->id,
            'employee_id' => $this->employee_id,
            'employee_name' => $this->employee?->full_name,
            'employee_code' => $this->employee?->employee_code,
            'title' => $this->title,
            'category' => $this->category,
            'description' => $this->description,
            'original_name' => $this->original_name,
            'mime_type' => $this->mime_type,
            'size' => $this->size,
            'human_size' => $this->humanSize(),
            'expiry_date' => $this->expiry_date?->format('Y-m-d'),
            'is_expired' => $this->isExpired(),
            'is_expiring_soon' => $this->isExpiringSoon(),
            'visible_to_employee' => $this->visible_to_employee,
            'uploaded_by_name' => $this->uploader?->name,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    public function toDetailArray(): array
    {
        return array_merge($this->toListArray(), [
            'department' => $this->employee?->department?->name,
            'designation' => $this->employee?->designation?->name,
        ]);
    }
}
