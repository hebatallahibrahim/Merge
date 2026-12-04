<?php

namespace App\Crs\Filament\Resources;

use App\Crs\Filament\Resources\CategoryResource\Pages;
use App\Crs\Filament\Resources\CategoryResource\Pages\CreateCategory;
use App\Crs\Filament\Resources\CategoryResource\Pages\EditCategory;
use App\Crs\Filament\Resources\CategoryResource\Pages\ListCategories;
use App\Crs\Filament\Support\Actions\FormModalActions;
use App\Crs\Filament\Support\Tables\CategoryTreeTable;
use App\Crs\Models\Category;
use App\Crs\Support\CategoryTree;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

use function Laravel\Prompts\select;

class CategoryResource extends BaseResource
{
    protected static ?string $model = Category::class;

    protected static ?int $navigationSort = 2;
    protected static ?string $navigationParentItem = 'Project Settings';
    // protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-group';

    // protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-rectangle-group';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('ViewAny:Category') ?? false;
    }



    public static function form(Schema $schema): Schema
    {
        // dd($options);
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(100)
                    ->unique(ignoreRecord: true), // DB has a unique index; avoid HTTP 500 (BUG-037)
                // Program type used in program codes (P-KE-EDU-2026-00001). A sub-sector code
                // overrides its main sector's code; leave empty to inherit.
                TextInput::make('code')
                    ->label('Project Type Code')
                    ->placeholder('e.g. EDU')
                    ->helperText('3 letters used in project codes. Leave empty on a sub-sector to use the main sector\'s code.')
                    ->maxLength(3)
                    ->regex('/^[A-Za-z]{3}$/')
                    ->dehydrateStateUsing(fn(?string $state): ?string => filled($state) ? strtoupper($state) : null),

                Select::make('main_category_id')
                    ->label('Belongs to')
                    ->options(fn(?Category $record): array => CategoryTree::parentOptions($record?->id))
                    ->native()
                    ->placeholder('Nothing: this is a top-level sector')
                    ->default(null)
                    ->live()
                    ->helperText(fn(Get $get): string => blank($get('main_category_id'))
                        ? 'Top-level sector.'
                        : 'Will be a ' . strtolower(CategoryTree::levelLabel(CategoryTree::depth((int) $get('main_category_id')) + 1)) . '.')
                    ->rule(fn(?Category $record): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($record): void {
                        if (blank($value)) {
                            return;
                        }

                        if ($message = CategoryTree::validateParent($record?->id, (int) $value)) {
                            $fail($message);
                        }
                    }),
                // ->options(Category::class)

                // Select::make('country')
                // ->options(
                //     collect($countries->all())
                // ->pluck('name.common','cca2')
                // ->toArray()
                // )
                // ->searchable()
                // ->required(),
            ])
            ->columns(1);
    }

    public static function table(Table $table): Table
    {
        $treeTable = new CategoryTreeTable(CategoryTree::class);

        return $treeTable->configure($table)
            ->columns($treeTable->columns(
                'Category',
                TextColumn::make('code')
                    ->label('Project code')
                    ->badge()
                    ->color('gray')
                    ->state(fn (Category $record): ?string => CategoryTree::effectiveCode($record->id))
                    ->description(fn (Category $record): ?string => blank($record->code)
                        && filled(CategoryTree::effectiveCode($record->id)) ? 'Inherited from parent' : null)
                    ->placeholder('Not configured')
                    ->copyable(),
            ))
            ->actions([
                FormModalActions::forCreate(Action::make('addChild'))
                    ->iconButton()
                    ->icon('heroicon-m-plus')
                    ->tooltip(fn(Category $record): string => 'Add ' . strtolower(CategoryTree::levelLabel(CategoryTree::depth($record->id) + 1)))
                    ->visible(fn(Category $record): bool => CategoryTree::depth($record->id) < CategoryTree::MAX_DEPTH)
                    ->modalHeading(fn(Category $record): string => 'Add ' . strtolower(CategoryTree::levelLabel(CategoryTree::depth($record->id) + 1)) . ' to ' . $record->name)
                    ->modalWidth('lg')
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(100)
                            ->unique(Category::class, 'name'),
                        TextInput::make('code')
                            ->label('Project Type Code')
                            ->placeholder('e.g. EDU')
                            ->helperText('Leave empty to use the parent\'s code.')
                            ->maxLength(3)
                            ->regex('/^[A-Za-z]{3}$/'),
                    ])
                    ->action(function (array $data, Category $record, $livewire): void {
                        (new Category())->forceFill([
                            'name' => $data['name'],
                            'code' => filled($data['code'] ?? null) ? strtoupper($data['code']) : null,
                            'main_category_id' => $record->id,
                        ])->save();

                        Notification::make()->title('Category added')->success()->send();

                        $livewire->dispatch('category-changed');
                    })
                    ->extraAttributes([
                        'class' => 'bg-[#FFFCED] text-[#856800] rounded-2xl p-2 mr-1 transition-colors',
                    ]),

                DeleteAction::make()
                    ->iconButton()
                    // Never delete a category that projects use (BUG-007) or that still has sub-categories.
                    ->before(function (DeleteAction $action, Category $record) {
                        if ($record->isInUse()) {
                            Notification::make()
                                ->title('This category is used by projects and cannot be deleted.')
                                ->body('Move those projects to another category first.')
                                ->danger()->send();
                            $action->cancel();

                            return;
                        }

                        if ($record->children()->exists()) {
                            Notification::make()
                                ->title('This category still has sub-categories.')
                                ->body('Move or delete them first.')
                                ->danger()->send();
                            $action->cancel();
                        }
                    })
                    ->extraAttributes([
                        'class' => 'bg-[#FFF0F2] dark:bg-rose-950/40 text-[#F43F5E] hover:bg-rose-100/80 rounded-2xl mr-1  transition-colors',
                    ])
                    ->after(fn($livewire) => $livewire->dispatch('category-changed')),

                FormModalActions::forEdit(EditAction::make())
                    ->iconButton()
                    ->modalHeading('Edit Category')
                    ->modalWidth('lg')
                    ->extraAttributes([
                        'class' => 'bg-[#FFF8F0] dark:bg-amber-950/40 text-[#D97706] hover:bg-amber-100/80 rounded-2xl  p-2 transition-colors',
                    ])
                    ->after(fn($livewire) => $livewire->dispatch('category-changed')),
            ])
            ->bulkActions([
                DeleteBulkAction::make()
                    ->action(function (\Illuminate\Support\Collection $records) {
                        // Delete only categories no project uses and that have no sub-categories (BUG-007).
                        [$blocked, $free] = $records->partition(
                            fn(Category $c) => $c->isInUse() || $c->children()->exists()
                        );

                        $free->each->delete();

                        if ($blocked->isNotEmpty()) {
                            Notification::make()
                                ->title($blocked->count() . ' categor' . ($blocked->count() === 1 ? 'y is' : 'ies are') . ' in use or still ha' . ($blocked->count() === 1 ? 's' : 've') . ' sub-categories and ' . ($blocked->count() === 1 ? 'was' : 'were') . ' not deleted.')
                                ->warning()->send();
                        }
                    }),
            ]);
    }
    // public static function table(Table $table): Table
    // {
    //     return $table
    //         ->paginated([12, 24, 36, 48])
    //         ->defaultPaginationPageOption(24)
    //         ->columns([
    //             Split::make([
    //                 TextColumn::make('name')
    //                     ->weight('bold')
    //                     ->size('xs')
    //                     ->tooltip(fn(string $state): string => $state)

    //                     ->searchable()
    //                     ->limit(20),
    //                 TextColumn::make('code')
    //                     ->badge()
    //                     ->color('gray')
    //                     ->placeholder('—')
    //             ]),
    //         ])
    //         ->contentGrid([
    //             'sm' => 1,
    //             'md' => 2,
    //             'lg' => 3,
    //             'xl' => 4,
    //         ])
    //         ->actions([
    //             DeleteAction::make()
    //                 ->iconButton()
    //                 // Never delete a category that projects use (BUG-007: it used to hard-delete them).
    //                 ->before(function (DeleteAction $action, Category $record) {
    //                     if ($record->isInUse()) {
    //                         \Filament\Notifications\Notification::make()
    //                             ->title('This category is used by projects and cannot be deleted.')
    //                             ->body('Move those projects to another category first.')
    //                             ->danger()->send();
    //                         $action->cancel();
    //                     }
    //                 })
    //                 ->extraAttributes([
    //                     'class' => 'bg-[#FFF0F2] dark:bg-rose-950/40 text-[#F43F5E] hover:bg-rose-100/80 rounded-2xl mr-1  transition-colors',
    //                 ])
    //                 ->after(fn($livewire) => $livewire->dispatch('category-changed')),

    //             EditAction::make()
    //                 ->iconButton()
    //                 ->modalHeading('Edit Category')
    //                 ->modalWidth('lg')
    //                 ->modalCancelAction(
    //                     fn(Action $action) => $action
    //                         ->label('Cancel')
    //                         ->icon('heroicon-m-x-circle')
    //                         ->extraAttributes(['class' => 'flex-1 justify-center bg-[#FFFCED] text-[#856800] order-first'])
    //                 )->modalSubmitAction(
    //                     fn(Action $action) => $action
    //                         ->label('Save')
    //                         ->icon('heroicon-m-bookmark')
    //                         ->color('primary')
    //                         ->extraAttributes(['class' => 'flex-1 justify-center order-last'])
    //                 )
    //                 ->extraAttributes([
    //                     'class' => 'bg-[#FFF8F0] dark:bg-amber-950/40 text-[#D97706] hover:bg-amber-100/80 rounded-2xl  p-2 transition-colors',
    //                 ])
    //                 ->after(fn($livewire) => $livewire->dispatch('category-changed')),
    //         ])
    //         ->bulkActions([
    //             DeleteBulkAction::make()
    //                 ->action(function (\Illuminate\Support\Collection $records) {
    //                     // Delete only categories no project uses (BUG-007).
    //                     [$inUse, $free] = $records->partition(fn(Category $c) => $c->isInUse());
    //                     $free->each->delete();
    //                     if ($inUse->isNotEmpty()) {
    //                         \Filament\Notifications\Notification::make()
    //                             ->title($inUse->count() . ' categor' . ($inUse->count() === 1 ? 'y is' : 'ies are') . ' used by projects and were not deleted.')
    //                             ->warning()->send();
    //                     }
    //                 }),
    //         ]);

    // }



    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCategories::route('/'),
            // 'create' => CreateCategory::route('/create'),
            // 'edit' => EditCategory::route('/{record}/edit'),
        ];
    }
}
