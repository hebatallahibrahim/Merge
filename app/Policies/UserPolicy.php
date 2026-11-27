<?php

declare(strict_types=1);

namespace App\Policies;

use App\Crs\Policies\UserPolicy as CrsUserPolicy;
use App\Enums\UserRole;
use App\Models\User;
use App\Platform\Module;
use Filament\Facades\Filament;

/**
 * One users table, two users screens. Each screen keeps its module's rule:
 * the wells Staff screen is for the wells Administrator, the CRS Users
 * screen follows the CRS (Shield) permissions. Outside a panel, the
 * default (wells) panel's rule.
 */
final readonly class UserPolicy
{
    public function __construct(private CrsUserPolicy $crs) {}

    public function viewAny(User $user): bool
    {
        return $this->decide($user, fn (): bool => $this->crs->viewAny($user));
    }

    public function view(User $user): bool
    {
        return $this->decide($user, fn (): bool => $this->crs->view($user));
    }

    public function create(User $user): bool
    {
        return $this->decide($user, fn (): bool => $this->crs->create($user));
    }

    public function update(User $user): bool
    {
        return $this->decide($user, fn (): bool => $this->crs->update($user));
    }

    public function delete(User $user, User $account): bool
    {
        // An Administrator cannot lock themselves out.
        return $this->decide($user, fn (): bool => $this->crs->delete($user), wells: ! $account->is($user));
    }

    public function deleteAny(User $user): bool
    {
        return $this->decide($user, fn (): bool => $this->crs->deleteAny($user), wells: false);
    }

    public function restore(User $user): bool
    {
        return $this->decide($user, fn (): bool => $this->crs->restore($user), wells: false);
    }

    public function restoreAny(User $user): bool
    {
        return $this->decide($user, fn (): bool => $this->crs->restoreAny($user), wells: false);
    }

    public function forceDelete(User $user): bool
    {
        return $this->decide($user, fn (): bool => $this->crs->forceDelete($user), wells: false);
    }

    public function forceDeleteAny(User $user): bool
    {
        return $this->decide($user, fn (): bool => $this->crs->forceDeleteAny($user), wells: false);
    }

    public function replicate(User $user): bool
    {
        return $this->decide($user, fn (): bool => $this->crs->replicate($user), wells: false);
    }

    public function reorder(User $user): bool
    {
        return $this->decide($user, fn (): bool => $this->crs->reorder($user), wells: false);
    }

    /** @param  \Closure(): bool  $crs */
    private function decide(User $user, \Closure $crs, bool $wells = true): bool
    {
        return match (Module::tryFrom((string) Filament::getCurrentOrDefaultPanel()?->getId())) {
            Module::Wells => $wells && $user->role === UserRole::Administrator,
            Module::Crs => $crs(),
            null => false,
        };
    }
}
