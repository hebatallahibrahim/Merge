<?php

declare(strict_types=1);

namespace App\Filament\Resources\EngineeringTemplates\Schemas;

use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\EngineeringTemplate;
use App\Domain\Engineering\Models\StageDeliverableDefinition;
use App\Domain\Engineering\Models\WellTypeStage;
use App\Domain\Project\Models\WellType;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * A template is the sixteen stages, each marked required, optional or
 * not used, and for each stage what it asks for (a photo, a link, a
 * written answer, ...). Each stage opens in place to show its items.
 */
class EngineeringTemplateForm
{
    private const REQUIREMENTS = [
        WellTypeStage::REQUIRED => 'Required',
        WellTypeStage::OPTIONAL => 'Optional',
        WellTypeStage::NOT_APPLICABLE => 'Not used',
    ];

    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    TextInput::make('name')
                        ->required()
                        ->maxLength(255)
                        ->unique(ignoreRecord: true)
                        ->placeholder('e.g. Small well (4 stages)'),

                    Toggle::make('is_active')
                        ->label('In use')
                        ->default(true)
                        ->inline(false),

                    Textarea::make('description')->rows(2)->columnSpanFull(),

                    CheckboxList::make('well_type_ids')
                        ->label('Default for these well types')
                        ->helperText('New projects of these types start with this template. A type has one default, so ticking it here moves it from its old template.')
                        // Inactive types this template already serves stay listed,
                        // or saving would quietly drop them.
                        ->options(fn (?EngineeringTemplate $record): array => WellType::query()
                            ->where(fn ($q) => $q->where('is_active', true)
                                ->when($record, fn ($q) => $q->orWhere('engineering_template_id', $record->getKey())))
                            ->orderBy('name')->pluck('name', 'id')->all())
                        ->columns(3)
                        ->columnSpanFull(),
                ]),

            Section::make('Stages')
                ->description('Open a stage to see and change what it asks for. Not used stages are marked not applicable on the project.')
                ->columnSpanFull()
                ->schema([
                    Repeater::make('stages')
                        ->hiddenLabel()
                        ->relationship()
                        ->addable(false)
                        ->deletable(false)
                        ->reorderable(false)
                        ->collapsible()
                        ->collapsed()
                        ->default(fn (): array => collect(EngineeringStage::cases())
                            ->map(fn (EngineeringStage $s): array => [
                                'stage' => $s->value,
                                'sequence' => $s->sequence(),
                                'requirement' => WellTypeStage::REQUIRED,
                            ])->all())
                        ->itemLabel(fn (array $state): string => self::itemLabel($state))
                        ->schema([
                            Hidden::make('stage'),
                            Hidden::make('sequence'),

                            ToggleButtons::make('requirement')
                                ->hiddenLabel()
                                ->options(self::REQUIREMENTS)
                                ->colors([
                                    WellTypeStage::REQUIRED => 'danger',
                                    WellTypeStage::OPTIONAL => 'info',
                                    WellTypeStage::NOT_APPLICABLE => 'gray',
                                ])
                                ->inline()
                                ->required()
                                ->live(),

                            Repeater::make('deliverables')
                                ->label('What this stage asks for')
                                ->relationship()
                                ->defaultItems(0)
                                ->addActionLabel('Add item')
                                ->columns(6)
                                ->visible(fn (callable $get): bool => $get('requirement') !== WellTypeStage::NOT_APPLICABLE)
                                ->helperText(fn (callable $get): string => self::generalList($get('stage')))
                                ->schema([
                                    TextInput::make('name')
                                        ->required()
                                        ->maxLength(255)
                                        ->placeholder('e.g. Drilling photographs')
                                        ->columnSpan(2),
                                    Select::make('type')
                                        ->label('Kind')
                                        ->options(StageDeliverableDefinition::TYPES)
                                        ->default('photo')
                                        ->required(),
                                    TextInput::make('minimum_count')
                                        ->label('How many')
                                        ->numeric()->minValue(1)->default(1)->required(),
                                    Toggle::make('is_required')
                                        ->label('Required')
                                        ->default(true)
                                        ->inline(false),
                                    TextInput::make('description')
                                        ->label('Note')
                                        ->maxLength(255),
                                ]),
                        ]),
                ]),
        ]);
    }

    /**
     * Makes this template the default for the given well types, and
     * stops it being the default for any type no longer ticked.
     *
     * @param  array<int, int>  $wellTypeIds
     */
    public static function makeDefaultFor(EngineeringTemplate $template, array $wellTypeIds): void
    {
        WellType::where('engineering_template_id', $template->getKey())
            ->whereNotIn('id', $wellTypeIds)
            ->update(['engineering_template_id' => null]);

        WellType::whereIn('id', $wellTypeIds)
            ->update(['engineering_template_id' => $template->getKey()]);
    }

    /** "4. Technical Feasibility Decision · Required · 2 items" */
    private static function itemLabel(array $state): string
    {
        $stage = $state['stage'] instanceof EngineeringStage
            ? $state['stage']
            : EngineeringStage::tryFrom((string) ($state['stage'] ?? ''));

        if ($stage === null) {
            return 'Stage';
        }

        $items = count($state['deliverables'] ?? []);
        $parts = [
            "{$stage->sequence()}. {$stage->label()}",
            self::REQUIREMENTS[$state['requirement'] ?? ''] ?? '',
        ];

        if ($items > 0 && ($state['requirement'] ?? null) !== WellTypeStage::NOT_APPLICABLE) {
            $parts[] = $items === 1 ? '1 item' : "{$items} items";
        }

        return implode(' · ', array_filter($parts));
    }

    /**
     * Under each stage, what it asks for when the template adds nothing
     * of its own, so leaving the list empty is a visible choice.
     */
    private static function generalList(mixed $stage): string
    {
        $value = $stage instanceof EngineeringStage ? $stage->value : (string) $stage;

        $general = StageDeliverableDefinition::where('stage', $value)
            ->whereNull('engineering_template_stage_id')
            ->whereNull('well_type_id')
            ->orderBy('id')
            ->get()
            ->map(fn (StageDeliverableDefinition $d): string => "{$d->name} ({$d->typeLabel()}, {$d->minimum_count})")
            ->implode('; ');

        return $general === ''
            ? 'Leave empty to ask for nothing at this stage.'
            : "Leave empty to use the general list: {$general}. Items added here replace it for this template.";
    }
}
