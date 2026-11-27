<?php

namespace App\Crs\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;

// use App\Crs\Models\Concerns\BelongsToTenant;
use App\Crs\Services\Users\UserAvatar;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\HasAvatar;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, HasAvatar
{
    // Until the users are merged, CRS accounts sign in through their own guard.
    // CRS roles were created for the 'web' guard; keep matching them.
    protected string $guard_name = 'web';

    // 'users' is the wells accounts table.
    protected $table = 'crs_users';

    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, LogsActivity, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'tenant_id',
    ];

    // public function tenant()
    // {
    //     return $this->belongsTo(Tenant::class);
    // }

    public function isSuperAdmin(): bool
    {
        // Only the super_admin role is Super Admin. Previously every 'admin' without a
        // tenant was treated as Super Admin, erasing the Admin / Super Admin split (BUG-013).
        return $this->hasRole('super_admin');
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'avatar_path',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function savedReportTypes(): HasMany
    {
        return $this->hasMany(SavedReportType::class);
    }

    public function getAvatarVersion(): ?string
    {
        $path = $this->avatar_path;
        if ($path === null) {
            return null;
        }

        $version = basename($path, '.webp');

        return Str::isUuid($version) && $path === UserAvatar::path((int) $this->getKey(), $version)
            ? $version
            : null;
    }

    public function getFilamentAvatarUrl(): ?string
    {
        $version = $this->getAvatarVersion();

        return $version === null ? null : route('user-avatars.show', ['user' => $this, 'version' => $version]);
    }

    public function getAvatarPreviewUrl(): ?string
    {
        $version = $this->getAvatarVersion();

        return $version === null ? null : route('user-avatars.preview', ['user' => $this, 'version' => $version]);
    }

    public function programComments(): HasMany
    {
        return $this->hasMany(ProgramComment::class);
    }

    public function programDiscussionSubscriptions(): HasMany
    {
        return $this->hasMany(ProgramDiscussionSubscription::class);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        // The central (landlord) panel is for Super Admins only (BUG-043).
        if ($panel->getId() === 'central') {
            return $this->hasRole('super_admin');
        }

        return $this->hasAnyRole([
            'super_admin',
            'admin',
            'data_entry',
            'reporter',
            'compliance',
            'auditor',
        ]);
    }

    protected static function booted(): void
    {
        static::updated(function (User $user) {
            if ($user->wasChanged('password')) {
                activity()->performedOn($user)->causedBy(auth()->user())
                    ->event('updated')->log('password changed');
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            // Audit security-relevant changes too (BUG-017). Password is never logged
            // as a value; a separate "password changed" event is recorded instead.
            ->logOnly(['name', 'email'])
            ->logOnlyDirty();
    }
}
