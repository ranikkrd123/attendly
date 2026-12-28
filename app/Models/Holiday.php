<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;

class Holiday extends Model
{
    protected $fillable = [
        'name',
        'date',
        'is_optional',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'date' => DateOnly::class,
            'is_optional' => 'boolean',
        ];
    }
}
