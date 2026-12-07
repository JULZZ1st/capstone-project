<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Crypt;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'role_id',
        'first_name',
        'last_name',
        'name',
        'email',
        'password',
        'must_change_password',
        'temporary_password_encrypted',
        'status',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'temporary_password_encrypted',
    ];

    /**
     * The attributes that should be cast to native types.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'last_login_at' => 'datetime',
        'password' => 'hashed',
        'must_change_password' => 'boolean',
    ];

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function workspaceMemberships(): HasMany
    {
        return $this->hasMany(WorkspaceMembership::class);
    }

    public function workspaces(): BelongsToMany
    {
        return $this->belongsToMany(Workspace::class, 'workspace_memberships')
            ->withPivot(['role_id', 'status', 'created_by'])
            ->withTimestamps();
    }

    public function createdContributions(): HasMany
    {
        return $this->hasMany(Contribution::class, 'created_by');
    }

    public function verifiedContributions(): HasMany
    {
        return $this->hasMany(Contribution::class, 'verified_by');
    }

    public function securityProfile(): HasOne
    {
        return $this->hasOne(UserSecurityProfile::class);
    }

    public function securityPermissions(): BelongsToMany
    {
        return $this->belongsToMany(SecurityPermission::class)
            ->withPivot('granted_by')
            ->withTimestamps();
    }

    public function securityActivityEvents(): HasMany
    {
        return $this->hasMany(SecurityActivityEvent::class);
    }

    public function hasSecurityPermission(string $key): bool
    {
        return $this->securityPermissions()->where('key', $key)->exists();
    }

    public function hasAnySecurityPermission(array $keys): bool
    {
        return $this->securityPermissions()->whereIn('key', $keys)->exists();
    }

    public function actedSecurityActivityEvents(): HasMany
    {
        return $this->hasMany(SecurityActivityEvent::class, 'actor_id');
    }

    public function hasRole(string|array $roles): bool
    {
        $roles = (array) $roles;

        return in_array($this->roleName(), $roles, true);
    }

    public function roleName(): ?string
    {
        $this->loadMissing('role');
        $name = $this->getRelation('role')?->name;

        if ($name !== null) {
            return $name;
        }

        // Fallback for legacy schema where `users` may still have a string `role` column
        // (kept during migrations). This preserves access checks for existing seeded
        // or migrated users until `role_id` is populated.
        return $this->getAttributes()['role'] ?? null;
    }

    public function roleDisplayName(): string
    {
        $this->loadMissing('role');
        $display = $this->getRelation('role')?->display_name;

        if ($display !== null) {
            return $display;
        }

        // If no Role relation exists or `role_id` is not set, try to resolve a display
        // name from the configured defaults for backward compatibility.
        $name = $this->roleName();

        if ($name && is_array(config('auth_defaults.roles')) && isset(config('auth_defaults.roles')[$name])) {
            return config('auth_defaults.roles')[$name]['display_name'] ?? ucfirst((string) $name);
        }

        return ucfirst((string) $name);
    }

    public function getTemporaryPasswordAttribute(): ?string
    {
        $encrypted = $this->getAttribute('temporary_password_encrypted');

        if (! is_string($encrypted) || trim($encrypted) === '') {
            return null;
        }

        try {
            $password = Crypt::decryptString($encrypted);

            return $password !== '' ? $password : null;
        } catch (\Throwable) {
            // Old, malformed, or APP_KEY-incompatible values must not take
            // down Staff Account Management. They cannot be displayed, but
            // the account's real hashed login password remains untouched.
            return null;
        }
    }

    public function hasTemporaryPassword(): bool
    {
        return $this->temporary_password !== null;
    }
}
