<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\Engineering\Models\FieldFormRecord;
use App\Domain\Project\Models\Project;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;

/**
 * Draws one engineering field form from its definition in
 * FieldFormCatalogue, so the eighteen sheets share one screen.
 *
 * The layout follows the paper: lettered sections, three answers to a
 * row, and the sheet's logs as tables whose rows are added as needed.
 */
final class FieldFormSchema
{
    /**
     * @param  array<string, mixed>  $form
     * @return list<Section>
     */
    public static function components(array $form): array
    {
        // Section A on the sheet. Project ID, country and site are already
        // on the project, so only what the project cannot know is asked.
        $sections = [
            Section::make('A. Record')
                ->columns(['default' => 1, 'md' => 3])
                ->compact()
                ->schema([
                    TextInput::make('asset_id')->label($form['asset_label'])->maxLength(255),
                    TextInput::make('district')->label('District')->maxLength(255),
                    TextInput::make('recorded_by_name')
                        ->label('Recorded by')
                        ->helperText("Completed by: {$form['completed_by']}")
                        ->maxLength(255),
                ]),
        ];

        foreach ($form['sections'] as $i => $section) {
            $sections[] = Section::make(chr(ord('B') + $i).'. '.$section['title'])
                ->description($section['hint'])
                ->columns(['default' => 1, 'md' => 3])
                ->compact()
                ->schema(array_map(self::field(...), $section['fields']));
        }

        return $sections;
    }

    /**
     * What a new record starts with: one empty row in each log, and the
     * rows the sheet prints itself already in place.
     *
     * @param  array<string, mixed>  $form
     * @return array<string, mixed>
     */
    public static function blank(array $form): array
    {
        $state = [];

        foreach ($form['sections'] as $section) {
            foreach ($section['fields'] as $field) {
                if ($field['type'] !== 'table') {
                    continue;
                }

                $first = $field['columns'][0]['key'];

                $state[$field['key']] = $field['rows'] === null
                    ? [[]]
                    : array_map(fn (string $label): array => [$first => $label], $field['rows']);
            }
        }

        return $state;
    }

    /**
     * A new sheet for this well: section A starts from what the project
     * already holds, so the district and the well's ID are not typed
     * twice (2 December 2026). Both stay editable, since the ID painted
     * on site or a drilling attempt can differ from the Project ID.
     *
     * @param  array<string, mixed>  $form
     * @return array<string, mixed>
     */
    public static function start(array $form, Project $project): array
    {
        return self::blank($form) + [
            'asset_id' => $project->project_id,
            'district' => $project->district,
            'recorded_by_name' => auth()->user()?->name,
        ];
    }

    /** @return array<string, mixed> a saved record as the screen takes it */
    public static function state(FieldFormRecord $record): array
    {
        return array_merge(
            self::blank($record->form() ?? ['sections' => []]),
            array_filter($record->data ?? [], fn ($value) => $value !== null && $value !== []),
            ['recorded_by_name' => $record->recorded_by_name],
        );
    }

    /** @param array<string, mixed> $field */
    private static function field(array $field): mixed
    {
        if ($field['type'] === 'table') {
            return self::table($field);
        }

        return self::input($field)->label($field['label']);
    }

    /** @param array<string, mixed> $field */
    private static function input(array $field): mixed
    {
        return match ($field['type']) {
            'area' => Textarea::make($field['key'])->rows(2)->columnSpanFull(),
            // Left blank where not measured, as the sheet instructs.
            'num' => TextInput::make($field['key'])->numeric(),
            'date' => DatePicker::make($field['key']),
            'datetime' => DateTimePicker::make($field['key'])->seconds(false),
            'pick' => Select::make($field['key'])->options(array_combine($field['options'], $field['options'])),
            default => TextInput::make($field['key'])->maxLength(255),
        };
    }

    /** @param array<string, mixed> $field */
    private static function table(array $field): Repeater
    {
        $printed = $field['rows'] !== null;

        $columns = [];

        foreach ($field['columns'] as $i => $column) {
            $input = self::input($column)->hiddenLabel();

            // The sheet prints this column itself (E14's tests, E16's checklist).
            $columns[] = $printed && $i === 0 ? $input->readOnly() : $input;
        }

        return Repeater::make($field['key'])
            ->hiddenLabel()
            ->table(array_map(fn (array $column): TableColumn => TableColumn::make($column['label']), $field['columns']))
            ->schema($columns)
            ->columnSpanFull()
            ->reorderable(false)
            ->addable(! $printed)
            ->deletable(! $printed)
            ->addActionLabel('Add row')
            ->defaultItems($printed ? count($field['rows']) : 1);
    }
}
