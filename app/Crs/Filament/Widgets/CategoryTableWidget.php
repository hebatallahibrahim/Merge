<?php

namespace App\Crs\Filament\Widgets;

use App\Crs\Models\Category;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class CategoryTableWidget extends BaseWidget
{
    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 4;

    public function table(Table $table): Table
    {
        // $categories = Category::withCount('projects')->get();
        // foreach ($categories as $category) {
        //     $labels[] = $category->name;
        //     $data[] = $category->projects_count;
        // }

        return $table
            ->query(
                Category::query()
                    ->join('crs_projects', 'crs_projects.category_id', '=', 'categories.id')
                    ->selectRaw('
                        categories.id,
                        categories.name,
                        COUNT(crs_projects.id) as projects_count,

                        SUM(crs_projects.shelter)as total_shelter,
                        SUM(crs_projects.liters)as total_liters,
                        SUM(crs_projects.wells)as total_wells,
                        SUM(crs_projects.families_households)as total_families,
                        SUM(crs_projects.individuals)as total_individuals,
                        SUM(crs_projects.total_beneficiaries)as total_beneficiaries,
                        SUM(crs_projects.meals)as total_meals,
                        SUM(crs_projects.masjid)as total_masjid,
                        SUM(crs_projects.orphans)as total_orphans,

                        (                
                            SUM(crs_projects.shelter) +
                            SUM(crs_projects.liters) +
                            SUM(crs_projects.wells) +
                            SUM(crs_projects.families_households) +
                            SUM(crs_projects.individuals) +
                            SUM(crs_projects.total_beneficiaries) +
                            SUM(crs_projects.meals) +
                            SUM(crs_projects.masjid) +
                            SUM(crs_projects.orphans) 
                        ) as grand_total
                    ')
                    ->groupBy('categories.id', 'categories.name')
                    ->having('projects_count', '>', 0)
            )
            ->columns([
                TextColumn::make('name')
                    ->label('Category'),

                TextColumn::make('projects_count')
                    ->label('Projects Count')
                    ->numeric()
                    ->alignCenter()
                    ->sortable(),

                TextColumn::make('total_shelter')
                    ->label('Shelter')
                    ->numeric()
                    ->alignCenter(),

                TextColumn::make('total_liters')
                    ->label('Liters')
                    ->numeric()
                    ->alignCenter(),

                TextColumn::make('total_wells')
                    ->label('Wells')
                    ->numeric()
                    ->alignCenter(),

                TextColumn::make('total_families')
                    ->label('Families')
                    ->numeric()
                    ->alignCenter(),

                TextColumn::make('total_individuals')
                    ->label('Individuals')
                    ->numeric()
                    ->alignCenter(),

                TextColumn::make('total_beneficiaries')
                    ->label('Beneficiaries')
                    ->numeric()
                    ->alignCenter(),

                TextColumn::make('total_meals')
                    ->label('Meals')
                    ->numeric()
                    ->alignCenter(),

                TextColumn::make('total_masjid')
                    ->label('Masjid')
                    ->numeric()
                    ->alignCenter(),

                TextColumn::make('total_orphans')
                    ->label('Orphans')
                    ->numeric()
                    ->alignCenter(),

                TextColumn::make('grand_total')
                    ->label('Total')
                    ->badge()
                    ->color('success')
                    ->numeric()
                    ->alignCenter(),
            ])
            // ->defaultSort('projects_count', 'desc')
            ->striped()
            ->paginated([5, 10, 25, 50, 'all'])
            ->defaultPaginationPageOption(5);
    }
}
