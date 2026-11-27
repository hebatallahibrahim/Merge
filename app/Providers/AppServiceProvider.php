<?php

namespace App\Providers;

use App\Crs\Models\Project as CrsProgramme;
use App\Crs\Models\User as CrsUser;
use App\Domain\Donation\Models\Donation;
use App\Domain\Engineering\Models\EngineeringTemplate;
use App\Domain\Engineering\Models\StageDeliverableDefinition;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Implementer\Models\ImplementerAgreement;
use App\Domain\Implementer\Models\ImplementerPrice;
use App\Domain\Project\Events\ProjectStageAdvanced;
use App\Domain\Project\Models\Project;
use App\Domain\Sponsorship\Models\SponsorshipItem;
use App\Domain\WaitingList\Models\WaitingListEntry;
use App\Http\Responses\LoginResponse;
use App\Http\Responses\LogoutResponse;
use App\Listeners\NotifyTeamOfStageChange;
use App\Models\User;
use App\Policies\DonationPolicy;
use App\Policies\EngineeringTemplatePolicy;
use App\Policies\ImplementerAgreementPolicy;
use App\Policies\ImplementerPolicy;
use App\Policies\ImplementerPricePolicy;
use App\Policies\ProjectPolicy;
use App\Policies\SponsorshipItemPolicy;
use App\Policies\StageDeliverableDefinitionPolicy;
use App\Policies\UserPolicy;
use App\Policies\WaitingListEntryPolicy;
use App\Support\SqliteMysqlFunctions;
use Filament\Actions\CreateAction;
use Filament\Auth\Http\Responses\Contracts\LoginResponse as LoginResponseContract;
use Filament\Auth\Http\Responses\Contracts\LogoutResponse as LogoutResponseContract;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One users model for both modules: CRS code naming App\Crs\Models\User
        // gets App\Models\User (see app/Crs/Models/User.php).
        if (! class_exists(CrsUser::class, false)) {
            class_alias(User::class, CrsUser::class);
        }

        // One sign-in for both modules: after signing in, the launcher (or the
        // page the person was going to); after signing out, the sign-in page.
        $this->app->bind(LoginResponseContract::class, LoginResponse::class);
        $this->app->bind(LogoutResponseContract::class, LogoutResponse::class);
    }

    public function boot(): void
    {
        Event::listen(ProjectStageAdvanced::class, NotifyTeamOfStageChange::class);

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
        // One users table, two users screens: each keeps its module's rule.
        Gate::policy(User::class, UserPolicy::class);

        // A CRS programme's wells (merge day 4). Declared here rather than in
        // the CRS model, which the port script rewrites on every sync.
        CrsProgramme::resolveRelationUsing(
            'wells',
            fn (CrsProgramme $programme) => $programme->hasMany(Project::class, 'crs_project_id'),
        );

        // Page actions show as a toolbar of icons over labels (the CRS
        // dashboard design), so the "New ..." buttons need an icon too.
        CreateAction::configureUsing(fn (CreateAction $action) => $action->icon('heroicon-o-document-plus'));

        // The CRS raw SQL uses MySQL functions; give SQLite (local, tests) stand-ins.
        Event::listen(ConnectionEstablished::class, fn (ConnectionEstablished $event) => SqliteMysqlFunctions::register($event->connection));
        foreach (DB::getConnections() as $connection) {
            SqliteMysqlFunctions::register($connection);
        }
    }
}
