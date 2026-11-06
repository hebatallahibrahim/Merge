<?php

declare(strict_types=1);

namespace App\Domain\Project\Actions;

use App\Domain\Implementer\Models\Implementer;
use App\Domain\Project\Exceptions\LocationRequestRefused;
use App\Domain\Project\Models\LocationRequest;
use App\Domain\Project\Models\Project;
use App\Domain\Project\States\DonationReceived;
use App\Mail\ChooseLocationMail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Emails a partner, or one of the charity's offices, a link to choose
 * where a well is built (6 November 2026), for a gift that came in
 * without a country.
 *
 * Sending again closes the earlier link, so only the newest email
 * works. Sent straight away rather than queued, since the hosting has
 * no queue worker.
 */
final readonly class RequestLocationByEmail
{
    public function handle(Project $project, string $email, ?Implementer $implementer = null): LocationRequest
    {
        if (! $project->status instanceof DonationReceived) {
            throw LocationRequestRefused::alreadyPlaced();
        }

        // One transaction with the send: if the email cannot go, no link
        // is recorded as sent and the earlier one still works.
        return DB::transaction(function () use ($project, $email, $implementer): LocationRequest {
            $project->locationRequests()
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->update(['expires_at' => now()]);

            $request = $project->locationRequests()->create([
                'implementer_id' => $implementer?->getKey(),
                'email' => trim($email),
                'token' => Str::random(48),
                'expires_at' => now()->addDays(LocationRequest::VALID_DAYS),
                'sent_by' => Auth::id(),
            ]);

            Mail::to($request->email)->send(new ChooseLocationMail($request));

            return $request;
        });
    }
}
