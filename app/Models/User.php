<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    public const ROLE_USER = 'user';

    public const ROLE_ADMIN = 'admin';

    // role and banned_at are deliberately not mass assignable.
    protected $fillable = ['name', 'email', 'avatar_url'];

    protected $hidden = ['remember_token'];

    protected $attributes = ['role' => self::ROLE_USER];

    protected function casts(): array
    {
        return ['banned_at' => 'datetime'];
    }

    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(CameraSubmission::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    /** Admins review the queue themselves, so the limit on reports is not for them. */
    public function hasReachedDailyLimit(): bool
    {
        return ! $this->isAdmin()
            && $this->submissions()->where('created_at', '>', now()->subDay())->count() >= CameraSubmission::DAILY_LIMIT;
    }

    public function isBanned(): bool
    {
        return $this->banned_at !== null;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isAdmin() && ! $this->isBanned();
    }
}
