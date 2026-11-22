<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Project\Support\ProjectLifecycleBlueprint;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

/**
 * A concept page: the client's project lifecycle sheet, laid out as a
 * wizard so the team can react to the shape before anything is built.
 *
 * Each main phase is a wizard step. Each sub-phase is a step of a second, vertical wizard inside it,
 * and each project step sits within its sub-phase, carrying its
 * procedure from the sheet. Everything comes from
 * ProjectLifecycleBlueprint; nothing is saved.
 */
class ProjectLifecycleWizard extends Page implements HasSchemas
{
    use InteractsWithSchemas;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-queue-list';

    protected static ?string $navigationLabel = 'Lifecycle wizard';

    protected static ?string $title = 'Project lifecycle';

    protected static ?int $navigationSort = 90;

    protected static ?string $slug = 'lifecycle-wizard';

    protected string $view = 'filament.pages.project-lifecycle-wizard';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Wizard::make($this->phaseSteps())
                    ->skippable()
                    ->persistStepInQueryString()
                    ->extraAttributes(['class' => 'wms-wizard-no-footer']),
            ]);
    }

    /** @return list<Step> */
    private function phaseSteps(): array
    {
        $phases = ProjectLifecycleBlueprint::phases();
        $steps = [];

        foreach ($phases as $p => $phase) {
            $number = $p + 1;
            $components = [];

            $subSteps = [];

            foreach ($phase['subs'] as $s => $sub) {
                $subSteps[] = $this->subPhaseStep($sub, "{$number}.".($s + 1));
            }

            // A second wizard, down the side, for the sub-phases.
            $components[] = Wizard::make($subSteps)
                ->key("sub-phases-{$phase['key']}")
                ->skippable()
                ->contained(false)
                ->extraAttributes(['class' => 'wms-wizard-vertical wms-wizard-no-footer']);

            $steps[] = Step::make($phase['label'])
                ->icon($phase['icon'])
                ->schema($components);
        }

        return $steps;
    }

    /** @param array<string, mixed> $sub */
    private function subPhaseStep(array $sub, string $code): Step
    {
        $isHold = $sub['kind'] === 'hold';
        $tabs = [];

        foreach ($sub['steps'] as $i => $step) {
            $tabs[] = $this->stepTab($step, "{$code}.".($i + 1), withStatus: ! $isHold);
        }

        $stepTabs = Tabs::make("Steps {$code}")
            ->key("steps-{$code}")
            ->extraAttributes(['class' => 'wms-tabs-wrap'])
            ->tabs($tabs);

        $step = Step::make($sub['label'])->key("sub-{$code}");

        if (! $isHold) {
            return $step
                ->icon('heroicon-o-document-text')
                ->schema([$stepTabs]);
        }

        $toggleKey = 'hold_'.Str::slug($code, '_');

        return $step
            ->icon('heroicon-o-pause-circle')
            ->schema([
                Callout::make('Only when something stops progress')
                    ->description('Raise a hold and the three steps below appear. Progress resumes only after the last one is verified.')
                    ->warning(),
                Toggle::make($toggleKey)
                    ->label($sub['toggle'].' raised on this project')
                    ->live()
                    ->dehydrated(false),
                $stepTabs->visible(fn (Get $get): bool => (bool) $get($toggleKey)),
            ]);
    }

    /**
     * One project step as a tab. The code ("1.1.1") only keeps field
     * state apart; it is never shown.
     *
     * @param  array<string, mixed>  $step
     */
    private function stepTab(array $step, string $code, bool $withStatus): Tab
    {
        return Tab::make($step['name'])
            ->key("tab-{$code}")
            ->schema([$this->stepCard($step, $code, $withStatus)]);
    }

    /** @param array<string, mixed> $step */
    private function stepCard(array $step, string $code, bool $withStatus): Section
    {
        $key = 's'.Str::slug($code, '_');
        $fields = [];

        if ($withStatus) {
            $fields[] = Select::make("{$key}.status")
                ->label('Step status')
                ->options(['not_started' => 'Not started', 'in_progress' => 'In progress', 'done' => 'Done', 'na' => 'Not applicable'])
                ->default('not_started')
                ->native(false)
                ->selectablePlaceholder(false);
        }

        foreach ($step['fields'] as $field) {
            $fields[] = $this->field($field, $key);
        }

        return Section::make()
            ->description($step['procedure'])
            ->secondary()
            ->compact()
            ->columns(['default' => 1, 'md' => 2])
            ->schema($fields);
    }

    /** @param array<string, mixed> $f */
    private function field(array $f, string $stepKey): mixed
    {
        $name = "{$stepKey}.".Str::slug($f['label'], '_');

        $component = match ($f['type']) {
            'text' => TextInput::make($name)
                ->placeholder($f['placeholder'] ?? null)
                ->disabled($f['disabled'] ?? false),
            'area' => Textarea::make($name)->rows(2),
            'date' => DatePicker::make($name)->native(false),
            'num' => TextInput::make($name)->numeric()->prefix($f['prefix'] ?? null),
            'pick' => Select::make($name)
                ->options(array_combine($f['options'], $f['options']))
                ->native(false),
            'yes' => Toggle::make($name)->inline(false),
            'file' => FileUpload::make($name),
            'checks' => CheckboxList::make($name)
                ->options(array_combine($f['options'], $f['options']))
                ->columns(['default' => 1, 'sm' => 2]),
        };

        $component->label($f['label'])->dehydrated(false);

        if (! empty($f['hint'])) {
            $component->helperText($f['hint']);
        }

        if (! empty($f['full'])) {
            $component->columnSpanFull();
        }

        return $component;
    }
}
