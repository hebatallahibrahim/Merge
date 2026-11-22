<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Actions;

use App\Domain\Document\Models\ProjectDocument;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Engineering\Models\StageDeliverableDefinition;
use App\Domain\Engineering\Models\StageDeliverableSubmission;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Notifications\TeamNotifier;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Hands in evidence for one item a stage asks for.
 *
 * Each link or file counts once, so "six drilling photographs" is six
 * of them. Every one is also filed under the project's Documents, so
 * there is one place to find everything about a well and nobody has to
 * add the same photograph twice.
 */
final readonly class SubmitStageDeliverable
{
    /** Deliverable types map onto the document types the Documents tab uses. */
    private const DOCUMENT_TYPES = [
        'document' => 'report',
        'photo' => 'photo',
        'video' => 'video',
        'test_result' => 'test_result',
        'form' => 'other',
        'link' => 'other',
    ];

    public function __construct(private TeamNotifier $notifier) {}

    /**
     * @param  array<int, string>  $links  Links (Drive, or anywhere else).
     * @param  array<int, string>  $uploads  Paths on the public disk.
     * @return int How many were added.
     */
    public function handle(
        ProjectEngineeringStage $stage,
        StageDeliverableDefinition $definition,
        array $links = [],
        array $uploads = [],
        ?string $note = null,
        ?string $text = null,
    ): int {
        if ($definition->stage !== $stage->stage) {
            throw InvalidProjectTransition::deliverableWrongStage();
        }

        if ($definition->isText()) {
            return $this->answer($stage, $definition, trim((string) $text));
        }

        $links = array_values(array_unique(array_filter(
            array_map(fn ($l) => trim((string) $l), $links),
            fn (string $l) => $l !== '',
        )));

        $bad = array_values(array_filter($links, fn (string $l) => ! self::isWebLink($l)));

        if ($bad !== []) {
            throw InvalidProjectTransition::deliverableInvalid($bad);
        }

        // The same link handed in twice is one piece of evidence, not two.
        // Links too long for file_url are only kept whole in metadata, so
        // that is where they are compared.
        $already = $stage->submissions()
            ->where('definition_id', $definition->getKey())
            ->get(['file_url', 'metadata'])
            ->map(fn (StageDeliverableSubmission $s) => $s->metadata['location'] ?? $s->file_url)
            ->filter()
            ->all();

        $items = [
            ...array_map(fn (string $url) => ['url' => $url, 'file_path' => null], array_diff($links, $already)),
            ...array_map(fn (string $path) => ['url' => null, 'file_path' => $path], $uploads),
        ];

        if ($items === []) {
            throw InvalidProjectTransition::deliverableInvalid();
        }

        $wasOwing = $stage->missingDeliverables() !== [];

        DB::transaction(function () use ($stage, $definition, $items, $note) {
            foreach ($items as $item) {
                $location = $item['url'] ?? $item['file_path'];

                StageDeliverableSubmission::create([
                    'project_engineering_stage_id' => $stage->getKey(),
                    'definition_id' => $definition->getKey(),
                    // The column is short; a long Drive link is kept whole
                    // in metadata and on the document instead.
                    'file_url' => mb_strlen($location) <= 255 ? $location : null,
                    'metadata' => ['source' => $item['url'] !== null ? 'link' : 'upload', 'location' => $location],
                    'submitted_by' => Auth::id(),
                ]);

                ProjectDocument::create([
                    'project_id' => $stage->project_id,
                    'engineering_stage_id' => $stage->getKey(),
                    'title' => $definition->name,
                    'type' => self::DOCUMENT_TYPES[$definition->type] ?? 'other',
                    'source' => $item['url'] !== null ? ProjectDocument::SOURCE_LINK : ProjectDocument::SOURCE_UPLOAD,
                    'url' => $item['url'],
                    'file_path' => $item['file_path'],
                    'document_date' => now(),
                    'note' => $note,
                    'added_by' => Auth::id(),
                ]);
            }

            // Evidence arriving means the stage is under way.
            // New evidence after a rejection puts the stage back in hand.
            if (in_array($stage->status, [ProjectEngineeringStage::PENDING, ProjectEngineeringStage::REJECTED], true)) {
                $stage->forceFill([
                    'status' => ProjectEngineeringStage::IN_PROGRESS,
                    'started_at' => now(),
                ])->save();
            }
        });

        // The item that completes a gate's checklist is what the approver
        // was waiting for.
        if ($stage->is_approval_gate && $wasOwing && $stage->missingDeliverables() === []) {
            $this->notifier->readyForApproval($stage);
        }

        return count($items);
    }

    /**
     * An item answered in words (a short report, a reading, a name).
     * Kept on the stage only: there is no file or link to file under
     * Documents.
     */
    private function answer(ProjectEngineeringStage $stage, StageDeliverableDefinition $definition, string $text): int
    {
        if ($text === '') {
            throw InvalidProjectTransition::answerRequired();
        }

        $wasOwing = $stage->missingDeliverables() !== [];

        DB::transaction(function () use ($stage, $definition, $text) {
            StageDeliverableSubmission::create([
                'project_engineering_stage_id' => $stage->getKey(),
                'definition_id' => $definition->getKey(),
                'metadata' => ['source' => 'text', 'text' => $text],
                'submitted_by' => Auth::id(),
            ]);

            // New evidence after a rejection puts the stage back in hand.
            if (in_array($stage->status, [ProjectEngineeringStage::PENDING, ProjectEngineeringStage::REJECTED], true)) {
                $stage->forceFill([
                    'status' => ProjectEngineeringStage::IN_PROGRESS,
                    'started_at' => now(),
                ])->save();
            }
        });

        if ($stage->is_approval_gate && $wasOwing && $stage->missingDeliverables() === []) {
            $this->notifier->readyForApproval($stage);
        }

        return 1;
    }

    /**
     * Only http and https. The link is opened from the project page, so a
     * javascript: or file: link would run or leak on whoever clicks it.
     */
    private static function isWebLink(string $link): bool
    {
        if (filter_var($link, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $scheme = strtolower((string) parse_url($link, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true)
            && (string) parse_url($link, PHP_URL_HOST) !== '';
    }
}
