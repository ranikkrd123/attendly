<?php

namespace App\Models;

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
            'date' => 'date',
            'is_optional' => 'boolean',
        ];
    }
}
