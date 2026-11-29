<?php

declare(strict_types=1);

namespace App\Platform\Search;

use App\Crs\Filament\Resources\PartnerResource;
use App\Crs\Filament\Resources\ProjectResource as ProgrammeResource;
use App\Crs\Models\Partner;
use App\Crs\Models\Project as Programme;
use App\Domain\Donation\Models\Donation;
use App\Domain\Project\Models\Project as Well;
use App\Filament\Resources\Donations\DonationResource;
use App\Filament\Resources\Projects\ProjectResource as WellResource;
use App\Models\User;
use App\Platform\Module;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * One search across both modules (merge mockup: the launcher's search and
 * Ctrl K in either module). Each group is searched only when the person may
 * open it, through the same rules as its own list: a partner sees only
 * their wells, and CRS records need the CRS permission.
 */
final readonly class PlatformSearch
{
    public const MIN_LENGTH = 2;

    private const PER_GROUP = 6;

    /**
     * @return list<array{label: string, module: Module, results: list<array{title: string, details: array<string, string>, url: string}>}>
     */
    public function search(string $query, ?User $user): array
    {
        $query = trim($query);

        if ($user === null || mb_strlen($query) < self::MIN_LENGTH) {
            return [];
        }

        $groups = [];

        if ($user->canOpen(Module::Wells)) {
            $groups[] = $this->group('Wells', Module::Wells, $this->wells($query, $user));

            if ($user->can('viewAny', Donation::class)) {
                $groups[] = $this->group('Gifts', Module::Wells, $this->gifts($query));
            }
        }

        if ($user->canOpen(Module::Crs)) {
            if ($user->can('ViewAny:Project')) {
                $groups[] = $this->group('Programmes', Module::Crs, $this->programmes($query, $user));
            }

            if ($user->can('ViewAny:Partner')) {
                $groups[] = $this->group('Partners', Module::Crs, $this->partners($query));
            }
        }

        return array_values(array_filter($groups, fn (array $group): bool => $group['results'] !== []));
    }

    private function group(string $label, Module $module, array $results): array
    {
        return ['label' => $label, 'module' => $module, 'results' => $results];
    }

    private function wells(string $query, User $user): array
    {
        // The wells list's own query, so a partner is held to their wells.
        $wells = Well::query()
            ->when($user->isPartner(), fn (Builder $q) => $q->where('implementer_id', $user->implementer_id ?? 0))
            ->where(fn (Builder $q) => $q
                ->where('project_id', 'like', $this->like($query))
                ->orWhere('village', 'like', $this->like($query))
                ->orWhere('dedication', 'like', $this->like($query)))
            ->with('country')
            ->orderBy('project_id')
            ->limit(self::PER_GROUP)
            ->get();

        return $wells->map(fn (Well $well): array => [
            'title' => $well->project_id,
            'details' => array_filter([
                'Stage' => $well->status?->label(),
                'Country' => $well->country?->name,
                'Village' => $well->village,
            ]),
            'url' => WellResource::getUrl('view', ['record' => $well], panel: Module::Wells->value),
        ])->all();
    }

    private function gifts(string $query): array
    {
        return Donation::query()
            ->where(fn (Builder $q) => $q
                ->where('reference', 'like', $this->like($query))
                ->orWhere('donor_name', 'like', $this->like($query))
                ->orWhere('donor_email', 'like', $this->like($query)))
            ->latest('id')
            ->limit(self::PER_GROUP)
            ->get()
            ->map(fn (Donation $gift): array => [
                'title' => (string) $gift->reference,
                'details' => array_filter(['Donor' => $gift->donor_name]),
                'url' => DonationResource::getUrl('view', ['record' => $gift], panel: Module::Wells->value),
            ])->all();
    }

    private function programmes(string $query, User $user): array
    {
        return Programme::query()
            ->where(fn (Builder $q) => $q
                ->where('project_code', 'like', $this->like($query))
                ->orWhere('title', 'like', $this->like($query)))
            ->orderByDesc('id')
            ->limit(self::PER_GROUP)
            ->get()
            ->map(fn (Programme $programme): array => [
                'title' => trim(($programme->project_code ?? '').' · '.Str::limit((string) $programme->title, 70), ' ·'),
                'details' => array_filter(['Status' => $programme->status?->getLabel()]),
                // The programme page for those who may open it; otherwise the
                // list, already searched for it.
                'url' => $user->can('update', $programme)
                    ? ProgrammeResource::getUrl('edit', ['record' => $programme], panel: Module::Crs->value)
                    : ProgrammeResource::getUrl('index', ['search' => $programme->project_code ?? $programme->title], panel: Module::Crs->value),
            ])->all();
    }

    private function partners(string $query): array
    {
        return Partner::query()
            ->where('name', 'like', $this->like($query))
            ->orderBy('name')
            ->limit(self::PER_GROUP)
            ->get()
            ->map(fn (Partner $partner): array => [
                'title' => (string) $partner->name,
                'details' => [],
                // Partners have no page of their own in the CRS: its list, searched.
                'url' => PartnerResource::getUrl('index', ['search' => $partner->name], panel: Module::Crs->value),
            ])->all();
    }

    private function like(string $query): string
    {
        return '%'.addcslashes($query, '%_\\').'%';
    }
}
