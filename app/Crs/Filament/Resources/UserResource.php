<?php

namespace App\Crs\Filament\Resources;

use App\Crs\Filament\Resources\UserResource\Pages;
use App\Crs\Filament\Resources\UserResource\Pages\CreateUser;
use App\Crs\Filament\Resources\UserResource\Pages\EditUser;
use App\Crs\Filament\Resources\UserResource\Pages\ListUsers;
use App\Crs\Filament\Traits\HasCustomBreadcrumbs;
use App\Crs\Filament\Traits\HasSuccessModal;
use App\Crs\Models\Tenant;
use App\Crs\Models\User;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Livewire\Component;
use Spatie\Permission\Models\Role;

class UserResource extends BaseResource
{
    use HasSuccessModal;
    protected static ?string $model = User::class;

    protected static ?string $navigationLabel = 'Users Management';

    protected static string|\UnitEnum|null $navigationGroup = 'MENU SETTINGS';
    protected static ?string $navigationParentItem = 'System';

    protected static ?int $navigationSort = 1;
    public ?Model $record = null;

    public function getSuccessModalSubtitle(): string
    {
        return 'You can view it from users tab';
    }

    // protected static ?string $navigationIcon = 'heroicon-o-bug-ant';
    // protected static ?string $activeNavigationIcon = 'heroicon-s-bug-ant';

    // protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    // protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-user-group';
    protected static bool $isScopedToTenant = false;

    // One users table for both modules. Partner logins belong to the wells
    // partners and never open the CRS.
    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return parent::getEloquentQuery()->where(fn (\Illuminate\Database\Eloquent\Builder $q) => $q->whereNull('role')->orWhere('role', '!=', \App\Enums\UserRole::Partner->value));
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('ViewAny:User') ?? false;
    }
    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')->required(),
                TextInput::make('email')->email()->required(),
                TextInput::make('password')->password()->required()->visibleOn('create'),
                // Select::make('tenant_id')
                //     ->label('Tenant')
                //     ->options(Tenant::pluck('name', 'id'))
                //     ->nullable()
                //     ->visible(fn() => auth()->user()->isSuperAdmin())
                //     ->searchable(),

                Select::make('roles')
                    ->label('Role')
                    ->relationship(
                        name: 'roles',
                        titleAttribute: 'name',
                        modifyQueryUsing: function ($query) {
                            $user = auth()->user();
                            if ($user && !$user->isSuperAdmin()) {
                                $query->where('name', '!=', 'super_admin');
                            }

                            return $query;
                        }
                    )
                    ->preload()
                    ->required()
                    ->visible(fn() => auth()->user()->hasAnyRole(['super_admin', 'admin']))
                    ->default(fn() => Role::where('name', 'data_entry')->value('id')),
            ]);
    }

    public static function createUserAction(): CreateAction
    {
        return CreateAction::make()
            ->label('Add New User')
            ->icon('heroicon-m-plus')
            ->modalHeading('Add New User')
            ->modalWidth('lg')
            ->createAnother(false)
            ->form([
                TextInput::make('name')
                    ->label('Full Name')
                    ->placeholder('e.g. Youssef Saad')
                    ->prefixIcon('heroicon-m-user')
                    ->required()
                    ->maxLength(255),

                TextInput::make('email')
                    ->label('Email Address')
                    ->email()
                    ->placeholder('e.g. user@crs.com')
                    ->prefixIcon('heroicon-m-envelope')
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->maxLength(255),

                TextInput::make('password')
                    ->label('Password')
                    ->password()
                    ->revealable()
                    ->prefixIcon('heroicon-m-lock-closed')
                    ->placeholder(
                        fn(string $operation): string => $operation === 'create'
                            ? 'Enter strong password'
                            : 'Leave blank to keep current password'
                    )
                    ->rule(Password::min(8)->letters()->numbers())
                    ->required(fn(string $operation): bool => $operation === 'create')
                    ->dehydrated(fn(?string $state): bool => filled($state))
                    ->helperText(
                        fn(string $operation): string => $operation === 'create'
                            ? 'Must be at least 8 characters long and include letters & numbers.'
                            : 'Leave empty unless you want to update the current password.'
                    ),

                Select::make('roles')
                    ->label('Assigned Role')
                    ->placeholder('Select user role...')
                    ->prefixIcon('heroicon-m-shield-check')
                    ->relationship(
                        name: 'roles',
                        titleAttribute: 'name',
                        modifyQueryUsing: fn(Builder $query) => static::assignableRoles($query)
                    )
                    // Displays 'Super Admin' instead of raw 'super_admin' in dropdown options
                    ->getOptionLabelFromRecordUsing(fn($record) => Str::headline($record->name))
                    ->multiple() // 👈 Enables multi-role selection
                    ->searchable()
                    ->preload()
                    ->native(false)
                    ->required()
                    ->helperText('Controls access permissions across resources and action buttons.'),
            ])
            ->modalCancelAction(
                fn(Action $action) => $action
                    ->label('Cancel')
                    ->icon('heroicon-m-x-circle')
                    ->extraAttributes(['class' => 'flex-1 justify-center bg-[#FFFCED] text-[#856800] order-first'])
            )
            ->modalSubmitAction(
                fn(Action $action) => $action
                    ->label('Create')
                    ->icon('heroicon-m-user-plus')
                    ->color('primary')
                    ->extraAttributes(['class' => 'flex-1 justify-center order-last'])
            )->after(function (Model $record, Component $livewire) {
                $livewire->createdRecordId = (string) $record->getKey();
                $livewire->dispatch('open-modal', id: $livewire->getSuccessModalId());
            });
    }

    public static function table(Table $table): Table
    {
        return $table
            ->heading('All Users')
            ->description(fn(): string => User::count() . ' Users')
            ->columns([
                ViewColumn::make('name')
                    ->label('Name')
                    ->view('crs.filament.tables.users.name')
                    ->disabledClick()
                    ->searchable()
                    ->sortable(),

                TextColumn::make('email')
                    ->label('Email Address')
                    ->icon('heroicon-m-envelope')
                    ->iconColor('gray')
                    ->searchable()
                    ->sortable()
                    ->copyable()
                    ->copyMessage('Email address copied')
                    ->alignCenter(),

                TextColumn::make('roles.name')
                    ->label('Role')
                    ->badge()
                    // Converts 'super_admin' into clean 'Super Admin' display text
                    ->formatStateUsing(fn(string $state): string => Str::headline($state))
                    // Distinct visual hierarchy per role
                    ->color(fn(string $state): string => match ($state) {
                        'super_admin' => 'danger',    // Red (Full System Power)
                        'admin' => 'primary',   // Accent Color (Administrative)
                        'programs_operation' => 'info',
                        'compliance_manager' => 'info',      // Dark Blue (Compliance Lead)
                        'compliance' => 'sky',       // Light Blue (Compliance Staff)
                        'auditor' => 'warning',   // Amber (Inspection & Audit)
                        'reporter' => 'gray',      // Slate Gray (Read-only/Reports)
                        'data_entry' => 'success',   // Green (Operational/Input)   
                        default => 'gray',
                    })
                    // Dynamic role icons for instant recognition
                    ->icon(fn(string $state): ?string => match ($state) {
                        'super_admin' => 'heroicon-m-shield-check',
                        'admin' => 'heroicon-m-user-group',
                        'programs_operation' => 'heroicon-m-briefcase',
                        'compliance_manager' => 'heroicon-m-clipboard-document-check',
                        'compliance' => 'heroicon-m-check-badge',
                        'auditor' => 'heroicon-m-magnifying-glass',
                        'reporter' => 'heroicon-m-chart-bar',
                        'data_entry' => 'heroicon-m-pencil-square',
                        default => null,
                    })
                    ->searchable()
                    ->alignCenter(),
            ])
            ->filters([
                SelectFilter::make('roles')
                    ->relationship('roles', 'name', modifyQueryUsing: fn(\Illuminate\Database\Eloquent\Builder $query) => static::assignableRoles($query))
                    ->label('Filter By Role')
                // ->preload(),
                // SelectFilter::make('tenant') // اكتب هنا اسم دالة العلاقة اللي جوه الموديل (tenant)
                //     ->relationship('tenant', 'name') // المعامل الأول: اسم العلاقة، المعامل الثاني: العمود اللي هيتعرض (name)
                //     ->label('Filter By Organization')
                //     ->searchable()
                //     ->preload(),
            ])
            ->deferFilters(false)
            ->recordActions([
                EditAction::make()
                    ->visible(fn(User $record): bool => static::canManageUser($record))
                    ->badge()
                    ->color('warning')
                    ->extraAttributes([
                        'class' => 'text-sm px-3 py-1.5 bg-white ', // Increases font size and badge padding
                    ])
                    ->modalHeading('Edit info')
                    ->modalWidth('lg')
                    ->form([
                        TextInput::make('name')
                            ->label('Full Name')
                            ->disabled(fn (User $record): bool => \App\Platform\SignInDetails::lockedFor($record))
                            ->helperText(fn (User $record): ?string => \App\Platform\SignInDetails::lockedFor($record) ? \App\Platform\SignInDetails::LOCKED_HINT : null)
                            ->placeholder('e.g. Youssef Saad')
                            ->prefixIcon('heroicon-m-user')
                            ->required()
                            ->maxLength(255),

                        TextInput::make('email')
                            ->label('Email Address')
                            ->disabled(fn (User $record): bool => \App\Platform\SignInDetails::lockedFor($record))
                            ->email()
                            ->placeholder('e.g. user@crs.com')
                            ->prefixIcon('heroicon-m-envelope')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(255),

                        TextInput::make('password')
                            ->label('Password')
                            ->disabled(fn (User $record): bool => \App\Platform\SignInDetails::lockedFor($record))
                            ->password()
                            ->revealable()
                            ->prefixIcon('heroicon-m-lock-closed')
                            ->placeholder(
                                fn(string $operation): string => $operation === 'create'
                                    ? 'Enter strong password'
                                    : 'Leave blank to keep current password'
                            )
                            ->rule(Password::min(8)->letters()->numbers())
                            ->required(fn(string $operation): bool => $operation === 'create')
                            ->dehydrated(fn(?string $state): bool => filled($state))
                            ->helperText(
                                fn(string $operation): string => $operation === 'create'
                                    ? 'Must be at least 8 characters long and include letters & numbers.'
                                    : 'Leave empty unless you want to update the current password.'
                            ),

                        Select::make('roles')
                            ->label('Assigned Role')
                            ->placeholder('Select user role...')
                            ->prefixIcon('heroicon-m-shield-check')
                            ->relationship(
                                name: 'roles',
                                titleAttribute: 'name',
                                modifyQueryUsing: fn(Builder $query) => static::assignableRoles($query)
                            )
                            // Displays 'Super Admin' instead of raw 'super_admin' in dropdown options
                            ->getOptionLabelFromRecordUsing(fn($record) => Str::headline($record->name))
                            ->multiple()
                            ->searchable()
                            ->preload()
                            ->native(false)
                            ->required()
                            ->helperText('Controls access permissions across resources and action buttons.'),
                    ])
                    ->modalCancelAction(
                        fn(Action $action) => $action
                            ->label('Cancel')
                            ->icon('heroicon-m-x-circle')
                            ->extraAttributes(['class' => 'flex-1 justify-center bg-[#FFFCED] text-[#856800] order-first'])
                    )
                    ->modalSubmitAction(
                        fn(Action $action) => $action
                            ->label('Save')
                            ->icon('heroicon-m-bookmark')
                            ->color('primary')
                            ->extraAttributes(['class' => 'flex-1 justify-center order-last'])
                    ),
                DeleteAction::make()
                    ->badge()
                    ->using(fn (User $record): bool => \App\Platform\AccountRemoval::remove($record, \App\Platform\Module::Crs))
                    // Nobody deletes their own account; only a Super Admin can touch Super Admins (BUG-013).
                    ->visible(fn(User $record): bool => static::canManageUser($record) && $record->isNot(auth()->user()))
                    ->extraAttributes([
                        'class' => 'text-sm px-3 py-1.5', // Increases font size and badge padding
                    ]),

            ])
            ->actionsColumnLabel(new HtmlString('<div class="text-center">Actions</div>'))
            ->actionsAlignment('center')
            ->toolbarActions([
                DeleteBulkAction::make()
                    ->action(fn(\Illuminate\Support\Collection $records) => $records
                        ->filter(fn(User $u) => static::canManageUser($u) && $u->isNot(auth()->user()))
                        ->each(fn (User $u): bool => \App\Platform\AccountRemoval::remove($u, \App\Platform\Module::Crs))),
            ]);
    }

    /**
     * Only a Super Admin can grant the super_admin role (BUG-013: an Admin could
     * make anyone, including themselves, Super Admin).
     */
    protected static function assignableRoles(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return auth()->user()?->hasRole('super_admin')
            ? $query
            : $query->where('name', '!=', 'super_admin');
    }

    /** Admins cannot edit or delete Super Admin accounts. */
    protected static function canManageUser(User $record): bool
    {
        return auth()->user()?->hasRole('super_admin') || !$record->hasRole('super_admin');
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            // 'create' => CreateUser::route('/create'),
            // 'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
