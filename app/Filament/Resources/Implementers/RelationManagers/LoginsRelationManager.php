<?php

declare(strict_types=1);

namespace App\Filament\Resources\Implementers\RelationManagers;

use App\Enums\PartnerPermission;
use App\Enums\UserRole;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Password;

/**
 * The partner's own logins (6 November 2026).
 *
 * Each sees only the wells this partner is building, hands in their
 * evidence and accepts their agreements. Set up by whoever runs
 * projects, since they decide who the charity works with.
 */
class LoginsRelationManager extends RelationManager
{
    protected static string $relationship = 'users';

    protected static ?string $title = 'Logins';

    protected static ?string $modelLabel = 'login';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return self::managesLogins();
    }

    // Since the merge the users table has a policy (for the two users
    // screens), so the rule for partner logins is stated here: whoever runs
    // projects, as before.
    protected function getCreateAuthorizationResponse(): Response
    {
        return self::managesLogins() ? Response::allow() : Response::deny();
    }

    protected function getEditAuthorizationResponse(Model $record): Response
    {
        return self::managesLogins() ? Response::allow() : Response::deny();
    }

    protected function getDeleteAuthorizationResponse(Model $record): Response
    {
        return self::managesLogins() ? Response::allow() : Response::deny();
    }

    private static function managesLogins(): bool
    {
        return auth()->user()?->role?->managesProjects() ?? false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(255),

            TextInput::make('email')
                ->email()
                ->required()
                ->maxLength(255)
                ->unique(User::class, 'email', ignoreRecord: true),

            TextInput::make('password')
                ->password()
                ->revealable()
                ->rule(Password::min(8))
                ->required(fn (string $operation): bool => $operation === 'create')
                // Left empty on edit, the password stays as it is.
                ->dehydrated(fn (?string $state): bool => filled($state))
                ->helperText(fn (string $operation): ?string => $operation === 'edit'
                    ? 'Leave empty to keep the current password.' : 'Give it to the partner yourself.'),

            // Only on this partner's own wells. Seeing the wells and their
            // stages comes with every login.
            CheckboxList::make('partner_permissions')
                ->label('This login may')
                ->options(PartnerPermission::options())
                ->default(PartnerPermission::all())
                // Logins made before the boxes existed may do everything.
                ->formatStateUsing(fn (?array $state): array => $state ?? PartnerPermission::all())
                ->bulkToggleable()
                ->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->where('role', UserRole::Partner->value))
            ->columns([
                TextColumn::make('name')->weight('bold'),
                TextColumn::make('email')->copyable(),
                TextColumn::make('partner_permissions')
                    ->label('May')
                    ->state(fn (User $record): string => $record->partner_permissions === null
                        || count($record->partner_permissions) === count(PartnerPermission::cases())
                        ? 'Everything'
                        : count($record->partner_permissions).' of '.count(PartnerPermission::cases()))
                    ->badge()
                    ->color('gray'),
                TextColumn::make('created_at')->label('Added')->date('d M Y'),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Add login')
                    // Always a partner login, whatever the form sends.
                    ->mutateDataUsing(fn (array $data): array => [...$data, 'role' => UserRole::Partner->value]),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
