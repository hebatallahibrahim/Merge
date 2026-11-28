<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Crs\Models\ProgramComment;
use App\Crs\Models\ProgramDiscussionSubscription;
use App\Crs\Models\SavedReportType;
use App\Crs\Services\Users\UserAvatar;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\Traits\HasRoles;

/**
 * What the CRS needs from a user, taken from the CRS User model when the two
 * systems were given one users table (day 3 of the merge). The CRS class name
 * App\Crs\Models\User is an alias of App\Models\User, so CRS code keeps working.
 *
 * Kept outside app/Crs because the port script rewrites that folder. If the
 * CRS changes its User model, bring the change here by hand: the port script
 * warns when it does.
 */
trait HasCrsAccount
{
    use HasRoles, LogsActivity;

    // CRS roles and permissions were created for the 'web' guard.
    protected string $guard_name = 'web';

    public static function bootHasCrsAccount(): void
    {
        static::updated(function (self $user): void {
            if ($user->wasChanged('password')) {
                activity()->performedOn($user)->causedBy(auth()->user())
                    ->event('updated')->log('password changed');
            }
        });
    }

    public function hasCrsAccess(): bool
    {
        // Any role opens the CRS: roles are the CRS's alone (the wells use
        // users.role), and the CRS makes new ones from its Roles screen. A
        // fixed list missed the live data's programs_operation and
        // compliance_manager, whose holders would have opened nothing
        // (found in the merge dry run, 28 November 2026).
        return $this->roles->isNotEmpty();
    }

    public function isSuperAdmin(): bool
    {
        // Only the super_admin role is Super Admin (CRS BUG-013).
        return $this->hasRole('super_admin');
    }

    public function savedReportTypes(): HasMany
    {
        return $this->hasMany(SavedReportType::class);
    }

    public function programComments(): HasMany
    {
        return $this->hasMany(ProgramComment::class);
    }

    public function programDiscussionSubscriptions(): HasMany
    {
        return $this->hasMany(ProgramDiscussionSubscription::class);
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

    public function getActivitylogOptions(): LogOptions
    {
        // Audit security-relevant changes too (CRS BUG-017). The password is
        // never logged as a value; "password changed" is recorded instead.
        return LogOptions::defaults()
            ->logOnly(['name', 'email'])
            ->logOnlyDirty();
    }
}
