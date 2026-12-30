<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Permission extends Model
{
    protected $fillable = [
        'module',
        'action',
        'label',
        'key',
    ];

    /** Leaves out the rows of removed modules, which stay in the database. */
    public function scopeInUse(Builder $query): void
    {
        $query->whereIn('permissions.module', array_keys(config('permissions', [])));
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'module' => $this->module,
            'action' => $this->action,
            'label' => $this->label,
            'key' => $this->key,
        ];
    }
}
