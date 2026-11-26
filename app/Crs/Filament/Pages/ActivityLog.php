<?php

namespace App\Crs\Filament\Pages;

use App\Crs\Models\User;
use App\Crs\Support\TenantContext;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Activitylog\Models\Activity;
use UnitEnum;

class ActivityLog extends Page implements HasTable
{
    //this file is not used // upgraded the package and created new one 
    use InteractsWithTable;

    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-queue-list';

    protected static BackedEnum|string|null $activeNavigationIcon = 'heroicon-s-queue-list';

    // protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';
    protected string $view = 'crs.filament.pages.activity-log';

    // protected static ?string $navigationLabel = 'Activity Log';
    // protected static UnitEnum|string|null $navigationGroup = 'System';

    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            // ->query(Activity::query()->latest())
            ->query(function () {
                $user = auth()->user();
                $query = Activity::query()->latest();

                if ($user->isSuperAdmin()) {
                    $tenantId = TenantContext::getSelectedTenantId();

                    if ($tenantId) {
                        return $query->where('tenant_id', $tenantId);
                    }

                    return $query;
                }

                return $query->whereHasMorph('causer', [User::class], function (Builder $q) use ($user) {
                    $q->where('tenant_id', $user->tenant_id);
                });
            })
            ->columns([
                TextColumn::make('causer.name')
                    ->label('User')
                    ->default('System')
                    ->searchable(),
                TextColumn::make('description')
                    ->label('Action')
                    ->badge()
                    ->color(fn($state) => match ($state) {
                        'created' => 'success',
                        'updated' => 'warning',
                        'deleted' => 'danger',
                        'logged in' => 'info',
                        'logged out' => 'gray',
                        default => 'gray',
                    }),
                TextColumn::make('subject_type')
                    ->label('Model')
                    ->formatStateUsing(fn($state) => $state ? class_basename($state) : '-'),
                TextColumn::make('properties')
                    ->label('Changes')
                    ->formatStateUsing(function ($state) {
                        if (blank($state)) {
                            return '-';
                        }
                        $data = match (true) {
                            is_string($state) => json_decode($state, true) ?? $state,
                            is_array($state) => $state,
                            is_object($state) && method_exists($state, 'toArray') => $state->toArray(),
                            default => $state,
                        };
                        if (!is_array($data)) {
                            return e((string) $data);
                        }
                        // Every key and value is escaped before the column renders as HTML (BUG-040).
                        $line = fn($v, $k) => e($k) . ': ' . e(is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (string) $v);
                        if (isset($data['attributes'])) {
                            return collect($data['attributes'])->map($line)->implode(' | ');
                        }

                        return collect($data)->map($line)->implode('<br>');
                    })
                    ->html()
                    ->wrap(),
                TextColumn::make('created_at')
                    ->label('Time')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('description')
                    ->label('Action')
                    ->options([
                        'created' => 'Created',
                        'updated' => 'Updated',
                        'deleted' => 'Deleted',
                        'logged in' => 'Login',
                        'logged out' => 'Logout',
                    ]),
            ]);
    }
}
