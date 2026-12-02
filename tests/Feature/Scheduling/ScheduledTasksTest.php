<?php

declare(strict_types=1);

namespace Tests\Feature\Scheduling;

use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScheduledTasksTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The live host disables proc_open, so every scheduled task must run
     * in-process. A Schedule::command() task spawns a child process and
     * failed there every morning (audit R-03).
     */
    public function test_every_scheduled_task_runs_in_process(): void
    {
        $events = $this->app->make(Schedule::class)->events();

        $this->assertNotEmpty($events);

        foreach ($events as $event) {
            $this->assertInstanceOf(CallbackEvent::class, $event, "{$event->description} would need proc_open");
        }
    }

    public function test_the_two_daily_tasks_are_scheduled_and_run(): void
    {
        $events = collect($this->app->make(Schedule::class)->events())->keyBy('description');

        $this->assertSame('0 8 * * *', $events['wms:agreement-renewals']->expression);
        $this->assertSame('15 8 * * *', $events['wms:due-alerts']->expression);

        foreach ($events as $event) {
            $event->run($this->app);
            $this->assertSame(0, $event->exitCode, "{$event->description} failed");
        }
    }
}
