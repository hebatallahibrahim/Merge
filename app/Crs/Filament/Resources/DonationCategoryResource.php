<?php

namespace App\Crs\Filament\Resources;

use App\Crs\Filament\Resources\DonationCategoryResource\Pages\ListDonationCategories;
use App\Crs\Filament\Support\Actions\FormModalActions;
use App\Crs\Filament\Support\Tables\CategoryTreeTable;
use App\Crs\Models\DonationCategory;
use App\Crs\Support\DonationCategoryTree;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

class DonationCategoryResource extends BaseResource
{
    protected static ?int $navigationSort = 3;

    protected static ?string $model = DonationCategory::class;

    protected static ?string $navigationParentItem = 'Program Settings';

    // protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-heart';

    // protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-heart';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('ViewAny:DonationCategory') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(100)
                    ->unique(ignoreRecord: true), // avoid HTTP 500 on duplicates (BUG-037)
                Select::make('main_category_id')
                    ->label('Belongs to')
                    ->options(fn (?DonationCategory $record): array => DonationCategoryTree::parentOptions($record?->id))
                    ->searchable()
                    ->placeholder('None (top-level donation category)')
                    ->rule(fn (?DonationCategory $record): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($record): void {
                        if (filled($value) && ($message = DonationCategoryTree::validateParent($record?->id, (int) $value))) {
                            $fail($message);
                        }
                    }),
            ])
            ->columns(1);
    }

    public static function table(Table $table): Table
    {
        $treeTable = new CategoryTreeTable(DonationCategoryTree::class);
        $refreshTabs = fn (ListDonationCategories $livewire) => $livewire->refreshTreeTabs();

        return $treeTable->configure($table)
            ->columns($treeTable->columns('Donation category'))
            ->actions([
                FormModalActions::forCreate(Action::make('addChild'))
                    ->iconButton()
                    ->icon('heroicon-m-plus')
                    ->authorize('create', DonationCategory::class)
                    ->visible(fn (DonationCategory $record): bool => DonationCategoryTree::depth($record->id) < DonationCategoryTree::MAX_DEPTH)
                    ->tooltip(fn (DonationCategory $record): string => 'Add ' . strtolower(DonationCategoryTree::levelLabel(DonationCategoryTree::depth($record->id) + 1)))
                    ->modalHeading(fn (DonationCategory $record): string => 'Add ' . strtolower(DonationCategoryTree::levelLabel(DonationCategoryTree::depth($record->id) + 1)) . ' to ' . $record->name)
                    ->modalWidth('lg')
                    ->schema([TextInput::make('name')->required()->maxLength(100)->unique(DonationCategory::class, 'name')])
                    ->action(function (Action $action, array $data, DonationCategory $record): void {
                        if ($message = DonationCategoryTree::validateParent(null, $record->id)) {
                            Notification::make()->title($message)->danger()->send();
                            $action->halt();
                        }

                        $record->children()->create(['name' => $data['name']]);
                        Notification::make()->title('Donation category added')->success()->send();
                    })
                    ->extraAttributes(['class' => 'bg-[#FFFCED] text-[#856800] rounded-2xl p-2 mr-1 transition-colors'])
                    ->after($refreshTabs),
                DeleteAction::make()
                    ->iconButton()
                    ->before(function (DeleteAction $action, DonationCategory $record): void {
                        if ($record->children()->exists()) {
                            Notification::make()->title('Move or delete its child categories first.')->warning()->send();
                            $action->cancel();
                        }
                    })
                    ->extraAttributes([
                        'class' => 'bg-[#FFF0F2] dark:bg-rose-950/40 text-[#F43F5E] hover:bg-rose-100/80 rounded-2xl mr-1 p-2 transition-colors',
                    ])
                    ->after($refreshTabs),
                FormModalActions::forEdit(EditAction::make())
                    ->iconButton()
                    ->modalHeading('Edit Donation Category')
                    ->modalWidth('lg')
                    ->extraAttributes([
                        'class' => 'bg-[#FFF8F0] dark:bg-amber-950/40 text-[#D97706] hover:bg-amber-100/80 rounded-2xl  p-2 transition-colors',
                    ])
                    ->after($refreshTabs),
            ])
            ->bulkActions([
                DeleteBulkAction::make()
                    ->before(function (DeleteBulkAction $action, Collection $records): void {
                        if ($records->contains(fn (DonationCategory $record): bool => $record->children()->exists())) {
                            Notification::make()->title('Move or delete the child categories before deleting their parents.')->warning()->send();
                            $action->cancel();
                        }
                    })
                    ->after($refreshTabs),
            ]);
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
            'index' => ListDonationCategories::route('/'),
            // 'create' => CreateDonationCategory::route('/create'),
            // 'edit' => EditDonationCategory::route('/{record}/edit'),
        ];
    }
}
