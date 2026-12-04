<?php

declare(strict_types=1);

namespace App\Platform;

/**
 * The two systems behind the one sign-in. The value is the Filament panel id,
 * so a panel and its module are the same thing.
 */
enum Module: string
{
    case Crs = 'crs';
    case Wells = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Crs => 'CRS · Programmes',
            self::Wells => 'Water Wells',
        };
    }

    /** The tab in the top bar's switch: short, so both fit by the logo. */
    public function shortLabel(): string
    {
        return match ($this) {
            self::Crs => 'CRS',
            self::Wells => 'Water Wells',
        };
    }

    public function tagline(): string
    {
        return match ($this) {
            self::Crs => 'Every sector, every country',
            self::Wells => 'Donation to inauguration',
        };
    }

    /** The badge letters on the launcher card and in the switcher. */
    public function badge(): string
    {
        return match ($this) {
            self::Crs => 'CRS',
            self::Wells => 'WMS',
        };
    }

    /**
     * The module's address. The wells panel keeps the id "admin" (its
     * routes, roles and links are named after it) but lives at /wells.
     */
    public function path(): string
    {
        return match ($this) {
            self::Crs => 'crs',
            self::Wells => 'wells',
        };
    }

    public function url(): string
    {
        return url('/'.$this->path());
    }
}
