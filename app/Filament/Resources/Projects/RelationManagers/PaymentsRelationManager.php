<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Domain\Payment\Models\ProjectPayment;
use App\Enums\PartnerPermission;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Money in from donors, and installments out to the partner.
 *
 * Recorded for visibility. There is no finance workflow here and no
 * connection to any accounting package.
 */
class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $title = 'Payments';

    /** A partner login sees this tab only if it is ticked on the login. */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->can('viewTab', [$ownerRecord, PartnerPermission::ViewPayments]) ?? false;
    }

    /**
     * Filament makes a tab read-only on a view page, and the edit page is
     * for Operations alone, which left Finance, Engineering and the other
     * working roles with no way to add a row. Each action here carries its
     * own role check, so the tab is left open and those decide.
     */
    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('direction')
                ->options([
                    ProjectPayment::DIRECTION_IN => 'Funds received from donors',
                    ProjectPayment::DIRECTION_OUT => 'Installment paid to partner',
                ])
                ->required()->live(),

            // A negative "payment" would quietly cut the funds on record.
            TextInput::make('amount')->numeric()->prefix('$')->minValue(0.01)->required(),

            Select::make('installment_percentage')
                ->label('Installment')
                ->options([70 => 'First (70%)', 30 => 'Final (30%)'])
                ->visible(fn (callable $get): bool => $get('direction') === ProjectPayment::DIRECTION_OUT),

            DatePicker::make('occurred_at')->label('Date')->default(now())->required(),
            Textarea::make('note')->rows(2),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            // A partner sees what it has been paid, not the gifts behind it.
            ->modifyQueryUsing(fn (Builder $query) => auth()->user()?->isPartner()
                ? $query->where('direction', ProjectPayment::DIRECTION_OUT)
                : $query)
            ->columns([
                TextColumn::make('direction')
                    ->label('Direction')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => $state === ProjectPayment::DIRECTION_IN
                        ? 'Received' : 'Paid out')
                    ->color(fn (?string $state): string => $state === ProjectPayment::DIRECTION_IN
                        ? 'success' : 'warning'),

                TextColumn::make('amount')->money('USD')->sortable(),

                TextColumn::make('installment_percentage')
                    ->label('Installment')
                    ->formatStateUsing(fn (?int $state): string => $state ? "{$state}%" : '—'),

                TextColumn::make('occurred_at')->label('Date')->date('d M Y')->sortable(),
                // Finance's own note on a payment is not for the partner paid.
                TextColumn::make('note')->limit(40)->placeholder('—')->toggleable()
                    ->visible(fn (): bool => ! (auth()->user()?->isPartner() ?? false)),
            ])
            ->headerActions([
                CreateAction::make()
                    // Money in and out is Finance's record to keep.
                    ->visible(fn (): bool => (auth()->user()?->role?->managesPayments() ?? false) && ! $this->getOwnerRecord()->isArchived())
                    ->mutateDataUsing(function (array $data): array {
                        $data['recorded_by'] = Auth::id();
                        $data['currency'] = $this->getOwnerRecord()->currency;

                        return $data;
                    }),
            ])
            ->defaultSort('occurred_at', 'desc');
    }
}
