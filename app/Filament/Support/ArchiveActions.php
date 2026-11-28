<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\Project\Actions\ArchiveProject;
use App\Domain\Project\Actions\ReopenArchivedProject;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Support\ArchiveChecklist;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Callout;

/**
 * Archive and Reopen for a finished well, offered on the project page.
 *
 * Archiving shows the checklist first: what the system can see is in the
 * record, what has to be confirmed by hand, and room for the exception
 * when something is missing.
 */
final class ArchiveActions
{
    /** @param  Closure|null  $then  Runs once the well is archived, e.g. to reload the page. */
    public static function archive(?Closure $then = null): Action
    {
        return Action::make('archive')
            ->label('Archive')
            ->icon('heroicon-o-archive-box')
            ->color('gray')
            ->visible(fn (Project $record): bool => auth()->user()?->can('archive', $record) ?? false)
            ->modalHeading('Archive this well')
            ->modalDescription('The record is kept and locked: nothing on it can be changed until an Administrator reopens it. The stage stays as it is.')
            ->modalSubmitActionLabel('Archive')
            ->schema(fn (Project $record): array => [
                ...array_map(
                    fn (array $check): Callout => $check['ok']
                        ? Callout::make($check['label'])->description('In the record.')->success()
                        : Callout::make($check['label'])->description($check['detail'])->warning(),
                    ArchiveChecklist::checks($record),
                ),
                CheckboxList::make('confirmed')
                    ->label('Confirm by hand')
                    ->visible(ArchiveChecklist::confirmations($record) !== [])
                    ->options(ArchiveChecklist::confirmations($record))
                    ->helperText('The system does not produce these yet, so it cannot check them for you.'),
                Textarea::make('exception')
                    ->label('Exception')
                    ->helperText('Only when something above is missing or left unticked: say why the well is archived without it. It is kept on the archive log.')
                    ->rows(2),
            ])
            ->action(function (Project $record, array $data) use ($then): void {
                $done = DomainStep::attempt(fn () => app(ArchiveProject::class)->handle(
                    $record,
                    array_values((array) ($data['confirmed'] ?? [])),
                    $data['exception'] ?? null,
                ));

                if ($done) {
                    Notification::make()->success()->title('Project archived')->send();
                    $then?->__invoke();
                }
            });
    }

    /** @param  Closure|null  $then  Runs once the well is reopened. */
    public static function reopen(?Closure $then = null): Action
    {
        return Action::make('reopenArchive')
            ->label('Reopen archived record')
            ->icon('heroicon-o-lock-open')
            ->color('warning')
            ->visible(fn (Project $record): bool => auth()->user()?->can('reopenArchive', $record) ?? false)
            ->modalHeading('Reopen this archived well')
            ->modalDescription('The record can be changed again until it is archived once more. Your name and the reason go on the archive log.')
            ->modalSubmitActionLabel('Reopen')
            ->schema([
                Textarea::make('reason')
                    ->label('Why does the record have to be reopened?')
                    ->required()
                    ->rows(3),
            ])
            ->action(function (Project $record, array $data) use ($then): void {
                $done = DomainStep::attempt(fn () => app(ReopenArchivedProject::class)->handle(
                    $record,
                    auth()->user(),
                    $data['reason'] ?? null,
                ));

                if ($done) {
                    Notification::make()->success()->title('Project reopened')->send();
                    $then?->__invoke();
                }
            });
    }
}
