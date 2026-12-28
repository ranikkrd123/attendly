<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Asset extends Model
{
    protected $fillable = [
        'asset_tag',
        'name',
        'category',
        'brand',
        'model',
        'serial_number',
        'purchase_date',
        'purchase_cost',
        'warranty_expires',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'purchase_date' => DateOnly::class,
            'purchase_cost' => 'decimal:2',
            'warranty_expires' => DateOnly::class,
        ];
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(AssetAssignment::class);
    }

    public function activeAssignment(): HasOne
    {
        return $this->hasOne(AssetAssignment::class)->whereNull('returned_at')->latestOfMany('assigned_at');
    }

    public function toListArray(): array
    {
        $active = $this->relationLoaded('activeAssignment')
            ? $this->activeAssignment
            : null;

        return [
            'id' => $this->id,
            'asset_tag' => $this->asset_tag,
            'name' => $this->name,
            'category' => $this->category,
            'brand' => $this->brand,
            'model' => $this->model,
            'serial_number' => $this->serial_number,
            'purchase_date' => $this->purchase_date?->format('Y-m-d'),
            'purchase_cost' => $this->purchase_cost !== null ? (float) $this->purchase_cost : null,
            'warranty_expires' => $this->warranty_expires?->format('Y-m-d'),
            'status' => $this->status,
            'notes' => $this->notes,
            'assignee' => $active ? [
                'employee_id' => $active->employee_id,
                'name' => $active->employee?->full_name,
                'employee_code' => $active->employee?->employee_code,
                'assigned_at' => $active->assigned_at?->toIso8601String(),
            ] : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    public function toDetailArray(): array
    {
        $data = $this->toListArray();
        $data['history'] = $this->assignments
            ->sortByDesc('assigned_at')
            ->map->toApiArray()
            ->values();

        return $data;
    }
}
