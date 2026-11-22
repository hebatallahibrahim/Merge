<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Actions;

use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\EngineeringTemplate;
use App\Domain\Engineering\Models\WellTypeStage;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Renames a template and changes which stages it uses, from the project's
 * Engineering tab now that templates are no longer in the side menu.
 *
 * Projects already on the template keep their stages: the change applies
 * to wells that pick it from now on, so nobody's checklist moves under
 * work already done. What each stage asks for is left as it is.
 */
final readonly class UpdateEngineeringTemplate
{
    /**
     * @param  array<int, string>  $stages  Stage values the template uses.
     * @param  array<int, string>  $optional  Of those, the optional ones.
     */
    public function handle(EngineeringTemplate $template, string $name, array $stages, array $optional = []): EngineeringTemplate
    {
        $name = trim($name);

        if ($name === '') {
            throw new InvalidArgumentException('Give the template a name.');
        }

        if (EngineeringTemplate::where('name', $name)->whereKeyNot($template->getKey())->exists()) {
            throw new InvalidArgumentException("There is already a template called \"{$name}\".");
        }

        return DB::transaction(function () use ($template, $name, $stages, $optional) {
            $template->update(['name' => $name]);

            foreach (EngineeringStage::cases() as $stage) {
                $template->stages()->updateOrCreate(
                    ['stage' => $stage->value],
                    [
                        'sequence' => $stage->sequence(),
                        'requirement' => match (true) {
                            ! in_array($stage->value, $stages, true) => WellTypeStage::NOT_APPLICABLE,
                            in_array($stage->value, $optional, true) => WellTypeStage::OPTIONAL,
                            default => WellTypeStage::REQUIRED,
                        },
                    ],
                );
            }

            return $template->refresh()->load('stages');
        });
    }
}
