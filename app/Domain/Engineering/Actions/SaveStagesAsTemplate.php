<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Actions;

use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\EngineeringTemplate;
use App\Domain\Engineering\Models\WellTypeStage;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Keeps a hand-picked set of stages as a named template, so the next
 * well like it is one click: the client's "custom template we can name
 * and use again". What each stage asks for comes from the general list,
 * as it does for custom stages.
 */
final readonly class SaveStagesAsTemplate
{
    /**
     * @param  array<int, string>  $stages  Stage values the template uses.
     * @param  array<int, string>  $optional  Of those, the optional ones.
     */
    public function handle(string $name, array $stages, array $optional = []): EngineeringTemplate
    {
        $name = trim($name);

        if ($name === '') {
            throw new InvalidArgumentException('Give the template a name.');
        }

        if (EngineeringTemplate::where('name', $name)->exists()) {
            throw new InvalidArgumentException("There is already a template called \"{$name}\".");
        }

        return DB::transaction(function () use ($name, $stages, $optional) {
            $template = EngineeringTemplate::create([
                'name' => $name,
                'description' => 'Saved from a project\'s custom stages.',
                'is_active' => true,
            ]);

            foreach (EngineeringStage::cases() as $stage) {
                $template->stages()->create([
                    'stage' => $stage->value,
                    'sequence' => $stage->sequence(),
                    'requirement' => match (true) {
                        ! in_array($stage->value, $stages, true) => WellTypeStage::NOT_APPLICABLE,
                        in_array($stage->value, $optional, true) => WellTypeStage::OPTIONAL,
                        default => WellTypeStage::REQUIRED,
                    },
                ]);
            }

            return $template->load('stages');
        });
    }
}
