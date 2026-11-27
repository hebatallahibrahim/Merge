<?php

namespace App\Crs\Listeners;

class LogSuccessfulLogout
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
        // One sign-in for both modules: only CRS users' sign-outs are CRS activity.
        if (! ($event->user instanceof \App\Models\User) || ! $event->user->hasCrsAccess()) {
            return;
        }

        activity()
            ->causedBy($event->user)
            ->withProperties(['ip' => request()->ip()])
            ->log('logged out');
    }
}
