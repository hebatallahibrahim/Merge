<?php

declare(strict_types=1);

// Written by tools/crs/port-crs.php. The CRS and the wells module share one
// users table and one model; CRS code that names App\Crs\Models\User gets
// App\Models\User. The CRS behaviour is in App\Models\Concerns\HasCrsAccount.
// AppServiceProvider registers the same alias, for an authoritative classmap.

if (! class_exists('App\Crs\Models\User', false)) {
    class_alias(App\Models\User::class, 'App\Crs\Models\User');
}
