<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Integration\Client\FakeVirtuousClient;
use App\Domain\Integration\Client\HttpVirtuousClient;
use App\Domain\Integration\Contracts\VirtuousClient;
use App\Domain\Project\Events\ProjectStageAdvanced;
use App\Listeners\PushProjectUpdateToVirtuous;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Register in bootstrap/providers.php.
 */
class IntegrationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Only production talks to the live CRM. Everywhere else records
        // calls instead of making them, because there is no sandbox.
        $this->app->bind(VirtuousClient::class, function () {
            return app()->environment('production')
                ? new HttpVirtuousClient
                : new FakeVirtuousClient;
        });
    }

    public function boot(): void
    {
        // Nothing is queued while the push is off (phase two): the listener
        // asks the switch itself (PushProjectUpdateToVirtuous::shouldQueue).
        Event::listen(ProjectStageAdvanced::class, PushProjectUpdateToVirtuous::class);
    }
}
