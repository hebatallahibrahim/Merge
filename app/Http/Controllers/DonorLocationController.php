<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Project\Actions\ChooseLocationFromDonor;
use App\Domain\Project\Exceptions\LocationRequestRefused;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\LocationRequest;
use App\Domain\Project\Models\Region;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The page the donor reaches from the choose-location email
 * (6 November 2026). No login: the unguessable token in the link is
 * the donor's key, and it works once.
 */
class DonorLocationController extends Controller
{
    public function show(string $token): View
    {
        $request = $this->find($token);

        if (($reason = $request->closedReason()) !== null) {
            return $this->closed($request, $reason);
        }

        $countries = $request->countries();

        return view('donor-location.show', [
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

    public function store(Request $http, string $token, ChooseLocationFromDonor $choose): View|RedirectResponse
    {
        $request = $this->find($token);

        $data = $http->validate([
            'country_id' => ['required', 'integer'],
            'region_id' => ['nullable', 'integer'],
        ], ['country_id.required' => 'Please choose a country.']);

        try {
            $project = $choose->handle(
                $request,
                Country::findOrFail($data['country_id']),
                filled($data['region_id'] ?? null) ? Region::find($data['region_id']) : null,
            );
        } catch (LocationRequestRefused $e) {
            if (($reason = $request->refresh()->closedReason()) !== null) {
                return $this->closed($request, $reason);
            }

            return back()->withErrors(['country_id' => $e->getMessage()])->withInput();
        }

        return view('donor-location.done', [
            'charity' => config('wms.agreement.charity'),
            'project' => $project,
            'place' => collect([$project->region?->name, $project->country?->name])->filter()->implode(', '),
        ]);
    }

    private function find(string $token): LocationRequest
    {
        return LocationRequest::with('project.donation.sponsorshipItem')
            ->where('token', $token)
            ->firstOrFail();
    }

    private function closed(LocationRequest $request, string $reason): View
    {
        return view('donor-location.closed', [
            'charity' => config('wms.agreement.charity'),
            'reason' => $reason,
            'project' => $request->project,
        ]);
    }
}
