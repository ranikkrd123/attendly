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

    protected $attributes = [
        'is_active' => true,
    ];

    protected static function booted(): void
    {
        // Deleting a user would also delete the imports, notices and announcements they created.
        static::deleting(function () {
            throw new \LogicException('User accounts are deactivated, not deleted.');
        });
    }

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'deactivated_at' => 'datetime',
            'password_reset_required_at' => 'datetime',
            'invited_at' => 'datetime',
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

    /** Admin-level access to the admin area. Each action there also needs its own permission. */
    public function isAdmin(): bool
    {
        $role = $this->activeRole();

        return $role?->access_level === 'admin';
    }

    public function isSuperAdmin(): bool
    {
        return $this->activeRole()?->slug === 'super_admin';
    }

    public function hasPermission(string $key): bool
    {
        return in_array($key, $this->permissionKeys(), true);
    }

    /** @return list<string> */
    public function permissionKeys(): array
    {
        $role = $this->activeRole();

        if (! $role) {
            return [];
        }

        if ($role->slug === 'super_admin') {
            return Permission::inUse()->pluck('key')->all();
        }

        return $role->permissions->pluck('key')->all();
    }

    /** False when the account, or the employee it belongs to, is inactive. */
    public function canSignIn(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $employee = $this->employee()->first(['id', 'user_id', 'status']);

        return ! $employee || $employee->status === 'active';
    }

    /** The current password is refused until the person sets a new one from an emailed link. */
    public function mustResetPassword(): bool
    {
        return $this->password_reset_required_at !== null;
    }

    /** A missing or disabled role gives no permissions. */
    private function activeRole(): ?Role
    {
        $role = $this->role_id ? $this->roleModel : null;

        return $role?->is_active ? $role : null;
    }
}
