<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shift extends Model
{
    protected $fillable = [
        'name',
        'code',
        'start_time',
        'end_time',
        'grace_minutes',
        'weekend_off',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'grace_minutes' => 'integer',
            'weekend_off' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** A night shift, such as 22:00 to 06:00. */
    public function crossesMidnight(): bool
    {
        return $this->end_time !== null && $this->end_time < $this->start_time;
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }
}
