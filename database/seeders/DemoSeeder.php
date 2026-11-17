<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Contract\Models\Contract;
use App\Domain\Donation\Models\Donation;
use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Engineering\Models\TechnicalChange;
use App\Domain\Engineering\Models\WellTypeStage;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Payment\Models\ProjectPayment;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\PaymentStatus;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\ProjectStatusHistory;
use App\Domain\Project\Models\Region;
use App\Domain\Project\Models\WellType;
use App\Domain\Sponsorship\Models\SponsorshipItem;
use App\Domain\WaitingList\Models\WaitingListEntry;
use Illuminate\Database\Seeder;

/**
 * Sample data for demonstration.
 *
 * Four projects, deliberately at four different points, so every part of
 * the system has something to show:
 *
 *   awaiting a country   nothing decided yet
 *   country assigned     destination chosen, no partner
 *   under construction   contracted, funded, drilling done
 *   closed               delivered and signed off
 *
 * Safe to run more than once; it clears its own records first.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->clear();

        $solarWell = WellType::where('slug', 'solar-well')->first();
        $deepWell = WellType::where('slug', 'deep-water-well')->first();

        $ghana = Country::where('iso_code', 'GH')->first();
        $benin = Country::where('iso_code', 'BJ')->first();
        $pakistan = Country::where('iso_code', 'PK')->first();

        $aldiaa = Implementer::where('name', 'ALDIAA SOCIETY')->first();
        $hin = Implementer::where('name', 'Help In Need')->first();

        // ---- one gift funding three wells -------------------------
        $item = SponsorshipItem::where('external_name', 'like', 'Solar Well%')->first();

        $donation = Donation::create([
            'reference' => 'DON-2026-00001',
            'donor_name' => 'Ahmed Hassan',
            'sponsorship_item_id' => $item?->id,
            'quantity' => 3,
            'amount' => 13678.26,
            'currency' => 'USD',
            'is_recurring' => false,
            'dedication' => 'In memory of Fatima Hassan',
            'received_at' => now()->subDays(24),
            'virtuous_gift_id' => 900001,
            'virtuous_contact_id' => 500042,
        ]);

        $each = round(13678.26 / 3, 2);

        // 1 — still waiting for someone to choose the country
        $this->project([
            'project_id' => 'PEN-SW-2026-0003',
            'donation_id' => $donation->id,
            'well_type_id' => $solarWell?->id,
            'status' => 'donation_received',
            'payment_status' => PaymentStatus::PartiallyFunded->value,
            'amount_received' => $each,
            'dedication' => $donation->dedication,
            'created_at' => now()->subDays(24),
        ]);

        // 2 — destination decided, no partner yet
        $beninProject = $this->project([
            'project_id' => 'BEN-SW-2026-0002',
            'donation_id' => $donation->id,
            'well_type_id' => $solarWell?->id,
            'country_id' => $benin?->id,
            'village' => 'Adjarra',
            'status' => 'country_assigned',
            'payment_status' => PaymentStatus::PartiallyFunded->value,
            'amount_received' => $each,
            'country_assignment_method' => 'assigned_by_manager',
            'country_assigned_at' => now()->subDays(18),
            'dedication' => $donation->dedication,
            'created_at' => now()->subDays(24),
        ]);
        $this->history($beninProject, 'donation_received', 'country_assigned',
            'Assigned to Benin by the programme manager.', 18);

        // 3 — the one in flight
        $ghanaProject = $this->project([
            'project_id' => 'GHA-SW-2026-0001',
            'donation_id' => $donation->id,
            'well_type_id' => $solarWell?->id,
            'country_id' => $ghana?->id,
            'implementer_id' => $aldiaa?->id,
            'village' => 'Techiman',
            'latitude' => 7.5906,
            'longitude' => -1.9390,
            'status' => 'construction',
            'payment_status' => PaymentStatus::FullyFunded->value,
            'contracted_amount' => 4200.00,
            'amount_received' => 4559.42,
            'actual_depth' => 62.50,
            'country_assignment_method' => 'direct',
            'country_assigned_at' => now()->subDays(20),
            'implementer_assigned_at' => now()->subDays(16),
            'dedication' => $donation->dedication,
            'created_at' => now()->subDays(24),
        ]);

        Contract::create([
            'reference' => 'CON-2026-00001',
            'project_id' => $ghanaProject->id,
            'implementer_id' => $aldiaa?->id,
            'contracted_price' => 4200.00,
            'currency' => 'USD',
            'project_title' => 'Techiman community solar well',
            'specifications' => 'Solar pump, 5,000 L tank, four water points.',
            'plaque_details' => 'In memory of Fatima Hassan',
            'expected_delivery' => now()->addDays(20),
            'signed_at' => now()->subDays(16),
        ]);

        ProjectPayment::create([
            'project_id' => $ghanaProject->id,
            'donation_id' => $donation->id,
            'direction' => ProjectPayment::DIRECTION_IN,
            'amount' => 4559.42,
            'currency' => 'USD',
            'occurred_at' => now()->subDays(22),
            'note' => 'Donor funds allocated to this well.',
        ]);

        ProjectPayment::create([
            'project_id' => $ghanaProject->id,
            'direction' => ProjectPayment::DIRECTION_OUT,
            'amount' => 2940.00,
            'installment_percentage' => 70,
            'currency' => 'USD',
            'occurred_at' => now()->subDays(15),
            'note' => 'First installment released to ALDIAA Society.',
        ]);

        foreach ([
            ['donation_received', 'country_assigned', 'Donor selected Ghana on the form.', 20],
            ['country_assigned', 'implementer_assigned', 'ALDIAA Society covers Ghana.', 16],
            ['implementer_assigned', 'contracted', 'Price fixed at the agreed rate.', 16],
            ['contracted', 'drilling', 'Funding and technical approvals both in place.', 12],
            ['drilling', 'construction', 'Drilling complete at 62.5 m. Yield acceptable.', 4],
        ] as [$from, $to, $note, $days]) {
            $this->history($ghanaProject, $from, $to, $note, $days);
        }

        TechnicalChange::create([
            'project_id' => $ghanaProject->id,
            'original_specification' => 'Solar pump rated for 45 m lift.',
            'revised_specification' => 'Solar pump rated for 70 m lift.',
            'technical_justification' => 'Water struck at 58 m rather than the 40 m estimated by the survey. The specified pump would not lift from that depth.',
            'is_major' => true,
            'status' => TechnicalChange::APPROVED,
            'requested_at' => now()->subDays(6),
            'approved_at' => now()->subDays(5),
            'decision_note' => 'Approved. Cost difference absorbed within contingency.',
        ]);

        // 4 — a completed well, from the Pakistan agreement
        $pakProject = $this->project([
            'project_id' => 'PAK-DW-2026-0001',
            'well_type_id' => $deepWell?->id,
            'country_id' => $pakistan?->id,
            'region_id' => Region::where('name', 'Sindh')->value('id'),
            'implementer_id' => $hin?->id,
            'village' => 'Thatta',
            'status' => 'closed',
            'payment_status' => PaymentStatus::FullyFunded->value,
            'contracted_amount' => 285.65,
            'amount_received' => 300.00,
            'actual_depth' => 78.00,
            'completed_at' => now()->subDays(9),
            'closed_at' => now()->subDays(7),
            'country_assignment_method' => 'waiting_list',
            'country_assigned_at' => now()->subDays(50),
            'implementer_assigned_at' => now()->subDays(46),
            'dedication' => 'Sadaqah Jariyah for the Siddiqui family',
            'created_at' => now()->subDays(55),
        ]);

        Contract::create([
            'reference' => 'CON-2026-00002',
            'project_id' => $pakProject->id,
            'implementer_id' => $hin?->id,
            'contracted_price' => 285.65,
            'currency' => 'USD',
            'project_title' => 'Thatta deep water well',
            'specifications' => 'Deep water well, hand pump, concrete apron.',
            'plaque_details' => 'Sadaqah Jariyah for the Siddiqui family',
            'signed_at' => now()->subDays(46),
        ]);

        foreach ([
            ['donation_received', 'country_assigned', 'Taken from the waiting list.', 50],
            ['country_assigned', 'implementer_assigned', 'Help In Need covers Pakistan.', 46],
            ['implementer_assigned', 'contracted', 'Priced under the 2026 MoU.', 46],
            ['contracted', 'drilling', 'Execution approved.', 40],
            ['drilling', 'construction', 'Completed at 78 m.', 24],
            ['construction', 'inauguration', 'Handed to the community.', 12],
            ['inauguration', 'closed', 'Technical acceptance and handover recorded.', 7],
        ] as [$from, $to, $note, $days]) {
            $this->history($pakProject, $from, $to, $note, $days);
        }

        // ---- waiting list ----------------------------------------
        foreach ([
            ['NE', 10, 9, true, true, 'Two villages assessed, both ready.'],
            ['ML', 20, 7, true, true, 'Site identified near Ségou.'],
            ['MZ', 30, 6, false, true, 'Awaiting site assessment.'],
            ['LR', 40, 4, false, false, 'No partner confirmed yet.'],
        ] as [$iso, $priority, $urgency, $ready, $partner, $note]) {
            WaitingListEntry::create([
                'country_id' => Country::where('iso_code', $iso)->value('id'),
                'priority' => $priority,
                'urgency' => $urgency,
                'is_ready' => $ready,
                'has_approved_implementer' => $partner,
                'is_active' => true,
                'note' => $note,
            ]);
        }
    }

    private function project(array $attributes): Project
    {
        $project = Project::create($attributes);

        $this->engineeringStages($project);

        return $project;
    }

    /**
     * Builds the checklist and advances it to match the project's stage,
     * so the engineering tab is not empty on the demo records.
     */
    private function engineeringStages(Project $project): void
    {
        $approvedUpTo = match ($project->status::getMorphClass()) {
            // From the enum, so the demo keeps up when stages are added.
            'closed' => count(EngineeringStage::cases()),
            'construction' => EngineeringStage::PostDrillingReview->sequence(),
            'country_assigned' => EngineeringStage::ExistingSourcesReview->sequence(),
            default => 0,
        };

        foreach (EngineeringStage::cases() as $stage) {
            $requirement = WellTypeStage::requirementFor($project->wellType, $stage);

            $status = match (true) {
                $requirement === WellTypeStage::NOT_APPLICABLE => ProjectEngineeringStage::NOT_APPLICABLE,
                $stage->sequence() <= $approvedUpTo => ProjectEngineeringStage::APPROVED,
                $stage->sequence() === $approvedUpTo + 1 => ProjectEngineeringStage::IN_PROGRESS,
                default => ProjectEngineeringStage::PENDING,
            };

            ProjectEngineeringStage::create([
                'project_id' => $project->id,
                'stage' => $stage->value,
                'sequence' => $stage->sequence(),
                'is_approval_gate' => $stage->isApprovalGate(),
                'is_recorded_outcome' => $stage->isRecordedOutcome(),
                'requirement' => $requirement,
                'status' => $status,
                'completed_at' => $status === ProjectEngineeringStage::APPROVED ? now()->subDays(5) : null,
                'approved_at' => $status === ProjectEngineeringStage::APPROVED ? now()->subDays(5) : null,
            ]);
        }
    }

    private function history(Project $project, string $from, string $to, string $note, int $daysAgo): void
    {
        ProjectStatusHistory::create([
            'project_id' => $project->id,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
            'changed_at' => now()->subDays($daysAgo),
        ]);
    }

    private function clear(): void
    {
        TechnicalChange::query()->delete();
        ProjectEngineeringStage::query()->delete();
        ProjectStatusHistory::query()->delete();
        ProjectPayment::query()->delete();
        Contract::query()->delete();
        Project::query()->delete();
        Donation::query()->delete();
        WaitingListEntry::query()->delete();
    }
}
