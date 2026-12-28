<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'role_id',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    public function roleModel(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function appNotifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    public function isAdmin(): bool
    {
        if ($this->role === 'admin') {
            return true;
        }

        return $this->relationLoaded('roleModel')
            ? $this->roleModel?->access_level === 'admin'
            : $this->roleModel()->where('access_level', 'admin')->exists();
    }

    public function hasPermission(string $key): bool
    {
        if ($this->role === 'admin' && ! $this->role_id) {
            return true;
        }

        $role = $this->relationLoaded('roleModel')
            ? $this->roleModel
            : $this->roleModel()->with('permissions')->first();

        if (! $role) {
            return false;
        }

        if ($role->slug === 'super_admin') {
            return true;
        }

        return $role->permissions->contains('key', $key);
    }

    /** @return list<string> */
    public function permissionKeys(): array
    {
        if ($this->role === 'admin' && ! $this->role_id) {
            return Permission::pluck('key')->all();
        }

        $role = $this->relationLoaded('roleModel')
            ? $this->roleModel
            : $this->roleModel()->with('permissions')->first();

        if (! $role) {
            return [];
        }

        if ($role->slug === 'super_admin') {
            return Permission::pluck('key')->all();
        }

        return $role->permissions->pluck('key')->all();
    }
}
