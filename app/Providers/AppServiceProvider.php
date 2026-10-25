<?php

namespace App\Providers;

use App\Domain\Project\Events\ProjectStageAdvanced;
use App\Listeners\NotifyTeamOfStageChange;
use Illuminate\Support\Facades\Event;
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
    }
}
