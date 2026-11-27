<?php

namespace App\Crs\Filament\Widgets;

use App\Crs\Models\Category;
use App\Crs\Models\Project;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class Pro extends BaseWidget
{
    // protected int | string | array $columnSpan = 'full';
    // protected static ?string $heading = 'تقرير المشاريع حسب الدولة';
    // protected static ?string $description = 'إجمالي عدد المشاريع والمبالغ المتفق عليها والمنفذة';
    // protected static ?string $pollingInterval = null; // '60s' لو عايز تحديث تلقائي
    // public function table(Table $table): Table
    // {
    //     return $table
    //         ->query($this->getTableQuery())
    //         ->columns([
    //             Tables\Columns\TextColumn::make('country')
    //                 ->label('الدولة')
    //                 ->sortable()
    //                 ->searchable(),

    //             Tables\Columns\TextColumn::make('total_projects')
    //                 ->label('عدد المشاريع')
    //                 ->sortable()
    //                 ->alignCenter(),

    //             Tables\Columns\TextColumn::make('total_agreement')
    //                 ->label('إجمالي المبلغ المتفق عليه')
    //                 ->money('USD')
    //                 ->sortable()
    //                 ->alignCenter(),

    //             Tables\Columns\TextColumn::make('total_completion')
    //                 ->label('إجمالي المبلغ المنفذ')
    //                 ->money('USD')
    //                 ->sortable()
    //                 ->alignCenter(),
    //         ])
    //         ->filters([
    //             Tables\Filters\SelectFilter::make('year')
    //                 ->label('السنة')
    //                 ->options(
    //                     Project::query()
    //                         ->selectRaw('YEAR(created_at) as year')
    //                         ->distinct()
    //                         ->orderByDesc('year')
    //                         ->pluck('year', 'year')
    //                         ->toArray()
    //                 )
    //                 ->default(now()->year)
    //                 ->placeholder('اختر السنة')
    //                 ->query(function (Builder $query, array $data): Builder {
    //                     if ($data['value']) {
    //                         return $query->whereYear('created_at', $data['value']);
    //                     }
    //                     return $query;
    //                 }),
    //         ])
    //         ->defaultSort('total_projects', 'desc')
    //         ->striped()
    //         ->paginated([10, 25, 50, 'all'])
    //         ->defaultPaginationPageOption(10);
    // }

    // /**
    //  * الاستعلام الأساسي للجدول
    //  */
    // protected function getTableQuery(): Builder
    // {
    //     return Project::query()
    //         ->select([
    //             'country',
    //             DB::raw('COUNT(*) as total_projects'),
    //             DB::raw('SUM(agreement_amount) as total_agreement'),
    //             DB::raw('SUM(completion_amount) as total_completion'),
    //         ])
    //         ->groupBy('country');
    // }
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
