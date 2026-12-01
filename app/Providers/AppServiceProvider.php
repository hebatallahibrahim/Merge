<?php

namespace App\Providers;

use App\Domain\Donation\Models\Donation;
use App\Domain\Engineering\Models\EngineeringTemplate;
use App\Domain\Engineering\Models\StageDeliverableDefinition;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Implementer\Models\ImplementerAgreement;
use App\Domain\Implementer\Models\ImplementerPrice;
use App\Domain\Lifecycle\Support\LifecycleObserver;
use App\Domain\Project\Events\ProjectStageAdvanced;
use App\Domain\Project\Models\Project;
use App\Domain\Sponsorship\Models\SponsorshipItem;
use App\Domain\WaitingList\Models\WaitingListEntry;
use App\Listeners\NotifyTeamOfStageChange;
use App\Policies\DonationPolicy;
use App\Policies\EngineeringTemplatePolicy;
use App\Policies\ImplementerAgreementPolicy;
use App\Policies\ImplementerPolicy;
use App\Policies\ImplementerPricePolicy;
use App\Policies\ProjectPolicy;
use App\Policies\SponsorshipItemPolicy;
use App\Policies\StageDeliverableDefinitionPolicy;
use App\Policies\WaitingListEntryPolicy;
use Filament\Actions\CreateAction;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Event::listen(ProjectStageAdvanced::class, NotifyTeamOfStageChange::class);

        // The Unified Program Lifecycle (Phase → Sub-Phase → Step) follows
        // every recorded change to a well by itself.
        LifecycleObserver::register();

        // Models live under App\Domain, so policies are mapped by hand
        // rather than left to name guessing. A model without a policy is
        // open to every role in Filament, which is how a Viewer could
        // create, edit and delete donations, partners and the rest.
        Gate::policy(Project::class, ProjectPolicy::class);
        Gate::policy(Donation::class, DonationPolicy::class);
        Gate::policy(Implementer::class, ImplementerPolicy::class);
        Gate::policy(ImplementerPrice::class, ImplementerPricePolicy::class);
        Gate::policy(ImplementerAgreement::class, ImplementerAgreementPolicy::class);
        Gate::policy(SponsorshipItem::class, SponsorshipItemPolicy::class);
        Gate::policy(StageDeliverableDefinition::class, StageDeliverableDefinitionPolicy::class);
        Gate::policy(EngineeringTemplate::class, EngineeringTemplatePolicy::class);
        Gate::policy(WaitingListEntry::class, WaitingListEntryPolicy::class);

        // Page actions show as a toolbar of icons over labels (the CRS
        // dashboard design), so the "New ..." buttons need an icon too.
        CreateAction::configureUsing(fn (CreateAction $action) => $action->icon('heroicon-o-document-plus'));
    }
}
