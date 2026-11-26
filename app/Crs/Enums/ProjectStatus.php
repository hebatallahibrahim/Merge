<?php

namespace App\Crs\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Colors\Color;

enum ProjectStatus: string implements HasLabel, HasColor, HasIcon
{
    case Draft = 'draft';
    case PreApproval = 'pre_approval';
    case Planned = 'planned';
    case Ongoing = 'ongoing';
    case Closed = 'closed';
    case Completed = 'completed';
    case Archived = 'archived';
    case HoldBlocked = 'hold_blocked';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::PreApproval => 'Pre-Approval',
            self::Planned => 'Planned',
            self::Ongoing => 'Ongoing',
            self::Closed => 'Closed',
            self::Completed => 'Completed',
            self::Archived => 'Archived',
            self::HoldBlocked => 'Hold & Blocked',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Draft => 'gray',
            self::PreApproval, self::Planned => 'warning',
            self::Ongoing => Color::hex('#E69AB9'),
            self::Closed => 'danger',
            self::Completed => 'success',
            self::Archived => 'gray',
            self::HoldBlocked => Color::hex('#EDDDBB'),
        };
    }

    public function getIcon(): ?string
    {
        return match ($this) {
            self::Draft => 'heroicon-o-document-text',
            self::PreApproval => 'heroicon-o-arrow-left-on-rectangle',
            self::Planned => 'heroicon-o-folder',
            self::Ongoing => 'heroicon-o-play',
            self::Completed => 'heroicon-o-check-circle',
            self::Closed => 'heroicon-o-lock-closed',
            self::Archived => 'heroicon-o-archive-box',
            self::HoldBlocked => 'heroicon-o-x-circle',
        };
    }

    public static function selectableOptions(): array
    {
        return collect(self::cases())
            ->reject(fn(self $status) => $status === self::Draft)
            ->mapWithKeys(fn(self $status) => [$status->value => $status->getLabel()])
            ->toArray();
    }
}