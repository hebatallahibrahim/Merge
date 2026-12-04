<?php

declare(strict_types=1);

namespace App\Filament\Resources\EngineeringTemplates\Tables;

use App\Domain\Engineering\Models\EngineeringTemplate;
use App\Domain\Engineering\Models\EngineeringTemplateStage;
use App\Filament\Resources\EngineeringTemplates\EngineeringTemplateResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

class EngineeringTemplatesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['stages', 'wellTypes'])->withCount('projects'))
            ->columns([
                TextColumn::make('name')->searchable()->weight('bold')->wrap()
                    ->description(fn (EngineeringTemplate $record): ?string => $record->description),

                TextColumn::make('summary')
                    ->label('Stages')
                    ->state(fn (EngineeringTemplate $record): string => $record->summary())
                    ->badge(),

                TextColumn::make('wellTypes.name')
                    ->label('Default For')
                    ->badge()
                    ->color('gray')
                    ->placeholder('—')
                    ->wrap(),

                TextColumn::make('projects_count')->label('Projects'),
                IconColumn::make('is_active')->label('In Use')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),

                // The quickest way to a new template is a copy of the
                // nearest one, then changing what differs.
                Action::make('duplicate')
                    ->label('Duplicate')
                    ->icon('heroicon-o-document-duplicate')
                    ->visible(fn (): bool => auth()->user()?->can('create', EngineeringTemplate::class) ?? false)
                    ->action(function (EngineeringTemplate $record, $livewire): void {
                        $copy = DB::transaction(function () use ($record) {
                            $copy = $record->replicate();
                            $copy->name = self::copyName($record->name);
                            $copy->save();

                            foreach ($record->stages()->with('deliverables')->get() as $stage) {
                                /** @var EngineeringTemplateStage $stage */
                                $newStage = $stage->replicate();
                                $newStage->engineering_template_id = $copy->getKey();
                                $newStage->save();

                                foreach ($stage->deliverables as $item) {
                                    $newItem = $item->replicate();
                                    $newItem->engineering_template_stage_id = $newStage->getKey();
                                    $newItem->save();
                                }
                            }

                            return $copy;
                        });

                        Notification::make()->success()->title("Created {$copy->name}")->send();

                        $livewire->redirect(EngineeringTemplateResource::getUrl('edit', ['record' => $copy]));
                    }),
            ])
            ->defaultSort('name');
    }

    private static function copyName(string $name): string
    {
        $candidate = "{$name} (copy)";
        $n = 2;

        while (EngineeringTemplate::where('name', $candidate)->exists()) {
            $candidate = "{$name} (copy {$n})";
            $n++;
        }

        return $candidate;
    }
}
