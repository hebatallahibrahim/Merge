<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Project\Actions\RecordChosenLocation;
use App\Domain\Project\Exceptions\LocationRequestRefused;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\LocationRequest;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\Region;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The page a partner or office reaches from the choose-location email
 * (6 November 2026). No login: the unguessable token in the link is
 * the key, and it works once.
 */
class ChooseLocationController extends Controller
{
    public function show(string $token): View
    {
        $request = $this->find($token);

        if (($reason = $request->closedReason()) !== null) {
            return $this->closed($request, $reason);
        }

        $countries = $request->countries();

        return view('choose-location.show', [
            'request' => $request,
            'project' => $request->project,
            'charity' => config('wms.agreement.charity'),
            'countries' => $countries,
            'regions' => Region::whereIn('country_id', $countries->pluck('id'))
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'country_id', 'name'])
                ->groupBy('country_id')
                ->map(fn ($regions) => $regions->map(fn (Region $r) => ['id' => $r->id, 'name' => $r->name])->values()),
        ]);
    }

    public function store(Request $http, string $token, RecordChosenLocation $record): View|RedirectResponse
    {
        $request = $this->find($token);

        $data = $http->validate([
            'country_id' => ['required', 'integer'],
            'region_id' => ['nullable', 'integer'],
            'new_region' => ['nullable', 'string', 'max:255'],
            'village' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
        ], [
            'country_id.required' => 'Please choose a country.',
            'latitude.required_with' => 'Please give both latitude and longitude, or neither.',
            'longitude.required_with' => 'Please give both latitude and longitude, or neither.',
        ]);

        try {
            $project = $record->handle(
                $request,
                Country::findOrFail($data['country_id']),
                region: filled($data['region_id'] ?? null) ? Region::find($data['region_id']) : null,
                newRegion: $data['new_region'] ?? null,
                village: $data['village'] ?? null,
                latitude: filled($data['latitude'] ?? null) ? (float) $data['latitude'] : null,
                longitude: filled($data['longitude'] ?? null) ? (float) $data['longitude'] : null,
            );
        } catch (LocationRequestRefused $e) {
            if (($reason = $request->refresh()->closedReason()) !== null) {
                return $this->closed($request, $reason);
            }

            return back()->withErrors(['country_id' => $e->getMessage()])->withInput();
        }

        return view('choose-location.done', [
            'charity' => config('wms.agreement.charity'),
            'project' => $project,
            'place' => self::place($project),
        ]);
    }

    private function find(string $token): LocationRequest
    {
        return LocationRequest::with(['project.donation.sponsorshipItem', 'implementer'])
            ->where('token', $token)
            ->firstOrFail();
    }

    private function closed(LocationRequest $request, string $reason): View
    {
        return view('choose-location.closed', [
            'charity' => config('wms.agreement.charity'),
            'reason' => $reason,
            'project' => $request->project,
            'place' => $request->project ? self::place($request->project) : '',
        ]);
    }

    private static function place(Project $project): string
    {
        return collect([$project->village, $project->region?->name, $project->country?->name])->filter()->implode(', ');
    }
}
