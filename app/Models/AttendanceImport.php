<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceImport extends Model
{
    protected $fillable = [
        'filename',
        'device_serial',
        'total_records',
        'imported_records',
        'skipped_records',
        'duplicate_records',
        'status',
        'preview_data',
        'imported_by',
    ];

    protected function casts(): array
    {
        return [
            'preview_data' => 'array',
        ];
    }

    public function importedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }

    public function punches(): HasMany
    {
        return $this->hasMany(AttendancePunch::class, 'import_batch_id');
    }

    public function dailyRecords(): HasMany
    {
        return $this->hasMany(AttendanceDaily::class, 'import_batch_id');
    }
}
