<?php

namespace App\Crs\Filament\Support\Tables;

use App\Crs\Support\CategoryTree;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

final class CategoryTreeTable
{
    /** @param class-string<CategoryTree> $tree */
    public function __construct(private readonly string $tree) {}

    public function configure(Table $table): Table
    {
        $levels = range(1, CategoryTree::MAX_DEPTH);

        return $table
            ->recordClasses(fn (Model $record): string => $this->depth($record) === 1
                ? 'category-tree-row category-tree-row--sector'
                : 'category-tree-row')
            ->paginated([10, 25, 50, 100])
            ->defaultPaginationPageOption(10)
            ->filters([
                SelectFilter::make('level')
                    ->options(array_combine($levels, array_map(
                        fn (int $depth): string => Str::plural(($this->tree)::levelLabel($depth)),
                        $levels,
                    )))
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereIn($query->qualifyColumn('id'), ($this->tree)::idsAtDepth((int) $data['value']))
                        : $query),
            ]);
    }

    /** @return list<TextColumn> */
    public function columns(string $nameLabel, TextColumn ...$additionalColumns): array
    {
        return [
            TextColumn::make('name')
                ->label($nameLabel)
                ->searchable()
                ->extraCellAttributes(['class' => 'category-tree-cell !py-0'])
                ->formatStateUsing(function (string $state, Model $record): HtmlString {
                    $depth = $this->depth($record);
                    $levelClass = match ($depth) {
                        1 => 'sector',
                        2 => 'subsector',
                        default => 'child',
                    };
                    $indent = ($depth - 1) * 1.125;
                    $branch = $depth > 1 ? '<span class="category-tree__branch" aria-hidden="true"></span>' : '';

                    return new HtmlString(
                        '<div class="category-tree-node category-tree-node--' . $levelClass . '" style="--category-indent: ' . $indent . 'rem">'
                        . $branch
                        . '<span class="category-tree__marker" aria-hidden="true"></span>'
                        . '<span class="category-tree__label">' . e($state) . '</span>'
                        . '</div>'
                    );
                }),
            TextColumn::make('level')
                ->label('Level')
                ->badge()
                ->state(fn (Model $record): string => ($this->tree)::levelLabel($this->depth($record)))
                ->icon(fn (Model $record): string => match ($this->depth($record)) {
                    1 => 'heroicon-m-squares-2x2',
                    2 => 'heroicon-m-square-3-stack-3d',
                    default => 'heroicon-m-tag',
                })
                ->color(fn (Model $record): string => match ($this->depth($record)) {
                    1 => 'primary',
                    2 => 'info',
                    default => 'gray',
                }),
            ...$additionalColumns,
            TextColumn::make('children_count')
                ->label('Direct children')
                ->counts('children')
                ->badge()
                ->alignCenter()
                ->color(fn ($state): string => (int) $state > 0 ? 'info' : 'gray')
                ->formatStateUsing(fn ($state): string => (int) $state > 0 ? number_format((int) $state) : 'None'),
        ];
    }

    /** @return array<string, Tab> */
    public function tabs(): array
    {
        $tree = $this->tree;
        $tabs = [
            'all' => Tab::make('All')
                ->icon('heroicon-m-queue-list')
                ->badge($tree::count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $tree::scope($query)),
        ];

        foreach ($tree::roots() as $root) {
            $ids = $tree::subtreeIds($root['id']);
            $tabs['sector-' . $root['id']] = Tab::make(Str::limit($root['name'], 18))
                ->badge(count($ids))
                ->modifyQueryUsing(fn (Builder $query): Builder => $tree::scope($query, $ids));
        }

        return $tabs;
    }

    private function depth(Model $record): int
    {
        return ($this->tree)::depth((int) $record->getKey());
    }
}
