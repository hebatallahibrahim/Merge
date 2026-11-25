<?php

declare(strict_types=1);

namespace App\Filament\Resources\Staff\Schemas;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\User;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class StaffForm
{
    /** @return array<string, string> every role but Partner */
    public static function roles(): array
    {
        return collect(UserRole::cases())
            ->reject(fn (UserRole $r): bool => $r->isPartner())
            ->mapWithKeys(fn (UserRole $r): array => [$r->value => $r->label()])
            ->all();
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(255),
            TextInput::make('email')
                ->email()
                ->required()
                ->maxLength(255)
                ->unique(User::class, 'email', ignoreRecord: true),
            Select::make('role')
                ->options(self::roles())
                ->required()
                // Changing your own role could leave nobody able to manage staff.
                ->disabled(fn (?User $record): bool => $record !== null && $record->is(auth()->user())),
            TextInput::make('password')
                ->password()
                ->revealable()
                ->minLength(10)
                ->required(fn (string $operation): bool => $operation === 'create')
                // Left empty on edit, the password stays as it is.
                ->dehydrated(fn (?string $state): bool => filled($state))
                ->helperText(fn (string $operation): string => $operation === 'edit'
                    ? 'Leave empty to keep the current password.' : 'Give it to the person yourself.'),
            // Clicked on per person (25 November 2026). An Administrator has
            // them all already, so the boxes are only for the other roles.
            CheckboxList::make('staff_permissions')
                ->label('Permissions')
                ->options(StaffPermission::options())
                ->helperText('On top of the role. Administrators have every permission.')
                ->columnSpanFull(),
        ])->columns(2);
    }
}
