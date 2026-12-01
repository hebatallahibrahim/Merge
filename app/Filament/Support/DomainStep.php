<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\Contract\Exceptions\AgreementRefused;
use App\Domain\Donation\Exceptions\DonorCommunicationRefused;
use App\Domain\Lifecycle\Exceptions\LifecycleRefused;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Exceptions\LocationRequestRefused;
use Filament\Notifications\Notification;
use Spatie\ModelStates\Exceptions\CouldNotPerformTransition;

/**
 * Runs one domain step from a button and turns a refusal into a message.
 *
 * The rules refuse on purpose (no funding yet, an approval missing), and
 * the person who clicked needs to read why. Left alone, the refusal
 * surfaces as a server error page, which reads as the system being
 * broken rather than the project not being ready.
 */
final class DomainStep
{
    /** @return bool  False when the step was refused. */
    public static function attempt(callable $step): bool
    {
        try {
            $step();

            return true;
        } catch (InvalidProjectTransition|AgreementRefused|LocationRequestRefused|DonorCommunicationRefused|LifecycleRefused $e) {
            self::refuse($e->getMessage());
        } catch (CouldNotPerformTransition) {
            self::refuse('This project cannot move to that stage from where it is now.');
        }

        return false;
    }

    private static function refuse(string $reason): void
    {
        Notification::make()
            ->danger()
            ->title('Not possible yet')
            ->body($reason)
            ->persistent()
            ->send();
    }
}
