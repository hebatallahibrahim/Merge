<?php

namespace App\Models;

use App\Domain\Implementer\Models\Implementer;
use App\Domain\Project\Models\Project;
use App\Enums\PartnerPermission;
use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\Concerns\HasCrsAccount;
use App\Platform\Module;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * One account for both systems. The wells role is the `role` column (empty
 * when the person has no wells access); CRS roles are spatie roles, see
 * HasCrsAccount.
 */
class User extends Authenticatable implements FilamentUser, HasAvatar
{
    use HasCrsAccount, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'implementer_id',
        'partner_permissions',
        'staff_permissions',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'avatar_path',
    ];

    /**
     * A new staff member starts with the ticks their role always had
     * (StaffPermission::defaultsFor), so who may sign or decide what does
     * not change until an Administrator changes it.
     */
    protected static function booted(): void
    {
        static::creating(function (self $user): void {
            if ($user->staff_permissions === null && ! $user->isPartner()) {
                $user->staff_permissions = StaffPermission::defaultsFor($user->role);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'partner_permissions' => 'array',
            'staff_permissions' => 'array',
        ];
    }

    /** The partner a partner login belongs to. Empty for the charity's staff. */
    public function implementer(): BelongsTo
    {
        return $this->belongsTo(Implementer::class);
    }

    public function isPartner(): bool
    {
        return $this->role?->isPartner() ?? false;
    }

    /** Whether this is the partner building the well. */
    public function isPartnerFor(?Project $project): bool
    {
        return $this->isPartner()
            && $this->implementer_id !== null
            && $project?->implementer_id === $this->implementer_id;
    }

    /**
     * Whether this partner login may do that on this well: it is the
     * partner building it, and the box is ticked on its login. A login
     * with no boxes saved may do everything, as logins did at first.
     */
    public function partnerMay(?Project $project, PartnerPermission $permission): bool
    {
        return $this->isPartnerFor($project) && $this->hasPartnerPermission($permission);
    }

    public function hasPartnerPermission(PartnerPermission $permission): bool
    {
        return $this->partner_permissions === null
            || in_array($permission->value, $this->partner_permissions, true);
    }

    /**
     * A grant ticked on this staff member (StaffPermission). An
     * Administrator has every one; a partner login has none.
     */
    public function hasStaffPermission(StaffPermission $permission): bool
    {
        if ($this->role === UserRole::Administrator) {
            return true;
        }

        if ($this->role === null || $this->isPartner()) {
            return false;
        }

        $granted = $this->staff_permissions ?? [];

        // Managing reports includes running them. A Viewer is read-only, so
        // a "manage" tick on one only lets them run reports, and signing,
        // deciding and reopening are changes a Viewer cannot make.
        if ($this->role === UserRole::Viewer && $permission !== StaffPermission::ViewReports) {
            return false;
        }

        return in_array($permission->value, $granted, true)
            || ($permission === StaffPermission::ViewReports && in_array(StaffPermission::ManageReports->value, $granted, true));
    }

    public function canAccessPanel(Panel $panel): bool
    {
        $module = Module::tryFrom($panel->getId());

        return $module !== null && $this->canOpen($module);
    }

    public function canOpen(Module $module): bool
    {
        return match ($module) {
            Module::Crs => $this->hasCrsAccess(),
            Module::Wells => $this->hasWellsAccess(),
        };
    }

    /** @return list<Module> the modules this person may open, in launcher order. */
    public function modules(): array
    {
        return array_values(array_filter(Module::cases(), fn (Module $module): bool => $this->canOpen($module)));
    }

    /**
     * Everyone with a wells role may look; what they can change is decided
     * by the policies. A partner login with no partner behind it would see
     * nothing at all, so it is kept out.
     */
    public function hasWellsAccess(): bool
    {
        return $this->role !== null && (! $this->isPartner() || $this->implementer_id !== null);
    }

    /** Whether this person runs that module's accounts. */
    public function administers(Module $module): bool
    {
        return match ($module) {
            Module::Crs => $this->can('ViewAny:User'),
            Module::Wells => $this->role === UserRole::Administrator,
        };
    }

    /**
     * Name, email and password belong to both modules at once. Only someone
     * who administers every module the account opens may change them, so an
     * admin of one module cannot take over an account in the other.
     */
    public function managesSignInOf(self $account): bool
    {
        foreach ($account->modules() as $module) {
            if (! $this->administers($module)) {
                return false;
            }
        }

        return true;
    }
}
