<?php

declare(strict_types=1);

namespace App\Filament\Resources\Staff\Schemas;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\User;
use App\Platform\SignInDetails;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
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
            // Shared with the CRS: see SignInDetails.
            TextInput::make('name')->required()->maxLength(255)
                ->disabled(fn (?User $record): bool => SignInDetails::lockedFor($record)),
            TextInput::make('email')
                ->email()
                ->required()
                ->maxLength(255)
                ->unique(User::class, 'email', ignoreRecord: true)
                ->disabled(fn (?User $record): bool => SignInDetails::lockedFor($record))
                ->helperText(fn (?User $record): ?string => SignInDetails::lockedFor($record) ? SignInDetails::LOCKED_HINT : null),
            Select::make('role')
                ->options(self::roles())
                ->required()
                ->live()
                // A new role brings that role's usual ticks, to adjust below.
                ->afterStateUpdated(fn (?string $state, Set $set) => self::tickDefaults(UserRole::tryFrom((string) $state), $set))
                // Changing your own role could leave nobody able to manage staff.
                ->disabled(fn (?User $record): bool => $record !== null && $record->is(auth()->user())),
            TextInput::make('password')
                ->password()
                ->revealable()
                ->minLength(10)
                ->required(fn (string $operation): bool => $operation === 'create')
                // Left empty on edit, the password stays as it is.
                ->dehydrated(fn (?string $state): bool => filled($state))
                ->disabled(fn (?User $record): bool => SignInDetails::lockedFor($record))
                ->helperText(fn (string $operation): string => $operation === 'edit'
                    ? 'Leave empty to keep the current password.' : 'Give it to the person yourself.'),

            // Clicked on per person (25 November 2026), and since 29 November
            // also who signs each gate, decides each change and reopens an
            // archived well. An Administrator has them all already, and a
            // Viewer stays read-only whatever is ticked.
            Section::make('Permissions')
                ->description('Choosing a role ticks what that role usually does; change the ticks for this person as needed. Administrators have every permission. A Viewer only reads, whatever is ticked.')
                ->columnSpanFull()
                ->columns(2)
                ->hidden(fn (Get $get): bool => $get('role') === UserRole::Administrator->value)
                ->schema(collect(StaffPermission::GROUPS)
                    ->map(fn (string $heading, string $group): CheckboxList => CheckboxList::make('permissions_'.$group)
                        ->label($heading)
                        ->options(StaffPermission::options($group))
                        ->bulkToggleable()
                        // Each group shows its share of the one list kept on the person.
                        ->afterStateHydrated(fn (CheckboxList $component, ?User $record) => $component->state(
                            array_values(array_intersect($record?->staff_permissions ?? [], array_keys(StaffPermission::options($group)))),
                        ))
                        ->dehydrated(false))
                    ->values()
                    ->all()),

            // The groups above, put back together as the one list saved.
            Hidden::make('staff_permissions')
                ->dehydrateStateUsing(fn (Get $get): array => collect(array_keys(StaffPermission::GROUPS))
                    ->flatMap(fn (string $group): array => (array) ($get('permissions_'.$group) ?? []))
                    ->filter(fn (mixed $value): bool => StaffPermission::tryFrom((string) $value) !== null)
                    ->unique()
                    ->values()
                    ->all()),
        ])->columns(2);
    }

    /** Ticks the role's usual permissions, keeping any report ticks given by hand. */
    private static function tickDefaults(?UserRole $role, Set $set): void
    {
        $defaults = StaffPermission::defaultsFor($role);

        foreach (array_keys(StaffPermission::GROUPS) as $group) {
            if ($group === 'reports') {
                continue;
            }

            $set('permissions_'.$group, array_values(array_intersect($defaults, array_keys(StaffPermission::options($group)))));
        }
    }
}
