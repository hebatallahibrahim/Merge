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
        // Wells sign-outs are not CRS activity.
        if (($event->guard ?? null) !== 'crs') {
            return;
        }

        activity()
            ->causedBy($event->user)
            ->withProperties(['ip' => request()->ip()])
            ->log('logged out');
    }
}
