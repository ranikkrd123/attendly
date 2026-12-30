<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'description',
        'access_level',
        'is_system',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class)->inUse();
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function toListArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'access_level' => $this->access_level,
            'is_system' => $this->is_system,
            'is_active' => $this->is_active,
            'users_count' => $this->users_count ?? $this->users()->count(),
            'permissions_count' => $this->permissions_count ?? $this->permissions()->count(),
        ];
    }

    public function toDetailArray(): array
    {
        return array_merge($this->toListArray(), [
            'permission_ids' => $this->permissions->pluck('id')->values(),
            'permission_keys' => $this->permissions->pluck('key')->values(),
        ]);
    }
}
