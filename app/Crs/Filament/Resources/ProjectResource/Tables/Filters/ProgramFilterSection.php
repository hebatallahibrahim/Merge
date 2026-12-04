<?php

namespace App\Crs\Filament\Resources\ProjectResource\Tables\Filters;

use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Support\Enums\Size;
use Illuminate\Support\HtmlString;

class ProgramFilterSection extends Section
{
    public function selectionCount(string ...$fields): static
    {
        return $this->collapsible()
            ->compact()
            ->afterHeader(static function (Section $component) use ($fields): array {
                $state = $component->getContainer()->getRawState();
                $count = array_sum(array_map(
                    static fn (string $field): int => count((array) data_get($state, $field)),
                    $fields,
                ));

                if ($count === 0) {
                    return [];
                }

                return [
                    Text::make(new HtmlString($count . '<span class="sr-only"> selected</span>'))
                        ->badge()
                        ->color('warning')
                        ->size(Size::Small),
                ];
            });
    }
}
