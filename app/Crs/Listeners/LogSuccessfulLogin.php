<?php

namespace App\Crs\Listeners;

class LogSuccessfulLogin
{
    /**
     * Create the event listener.
     */
    public function __construct()
    {
        //
    }

    /**
     * Handle the event.
     */
    public function handle(object $event): void
    {
        // One sign-in for both modules: only CRS users' sign-ins are CRS activity.
        if (! ($event->user instanceof \App\Models\User) || ! $event->user->hasCrsAccess()) {
            return;
        }

        activity()
            ->causedBy($event->user)
            ->withProperties(['ip' => request()->ip()])
            ->log('logged in');
    }
}
