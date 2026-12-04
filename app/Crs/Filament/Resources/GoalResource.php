<?php

namespace App\Crs\Filament\Resources;

use App\Crs\Filament\Support\Actions\FormModalActions;
use App\Crs\Filament\Resources\GoalResource\Pages;
use App\Crs\Filament\Resources\GoalResource\Pages\CreateGoal;
use App\Crs\Filament\Resources\GoalResource\Pages\EditGoal;
use App\Crs\Filament\Resources\GoalResource\Pages\ListGoals;
use App\Crs\Models\Goal;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class GoalResource extends BaseResource
{
    protected static ?int $navigationSort = 1;

    protected static ?string $model = Goal::class;

    protected static ?string $navigationParentItem = 'Project Settings';

    // protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    // protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-squares-2x2';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('ViewAny:Goal') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Goal Name')
                    ->placeholder('Write aname')
                    ->required(),

                Textarea::make('description')
                    ->label('Description')
                    ->placeholder('Write your description')
                    ->markOptional()
                    ->rows(4),
            ])
            ->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->paginated([12, 24, 36])
            ->defaultPaginationPageOption(12)
            ->contentGrid([
                'md' => 2,
                'lg' => 3,
                'xl' => 4,
            ])
            ->content(fn($records) => view('crs.filament.resources.goals.grid', ['records' => $records]))
            ->filters([
                //
            ])
            ->recordActions([
                FormModalActions::forEdit(EditAction::make())
                    ->modalHeading('Edit Goal')
                    ->modalWidth('lg'),

                DeleteAction::make(),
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
            'index' => ListGoals::route('/'),
            // 'create' => CreateGoal::route('/create'),
            // 'edit' => EditGoal::route('/{record}/edit'),
        ];
    }
}
