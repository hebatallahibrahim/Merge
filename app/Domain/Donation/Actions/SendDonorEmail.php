<?php

declare(strict_types=1);

namespace App\Domain\Donation\Actions;

use App\Domain\Document\Models\ProjectDocument;
use App\Domain\Donation\Exceptions\DonorCommunicationRefused;
use App\Domain\Donation\Models\Donation;
use App\Domain\Donation\Models\DonorCommunication;
use App\Domain\Donation\Support\DonorEmailTemplates;
use App\Domain\Project\Models\Project;
use App\Enums\UserRole;
use App\Mail\DonorUpdateMail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Sends Donor Care's email to a donor, or keeps it as a draft (the
 * client's Donor Care workflow, 28 November 2026, Screen 03).
 *
 * The email is recorded in the donor's communication history, and a
 * template email moves the donation's communication status with it. If
 * the mail server refuses it, nothing is recorded: the history only shows
 * what the donor was actually sent.
 */
final readonly class SendDonorEmail
{
    /**
     * @param  array{to_email?: ?string, subject?: ?string, body?: ?string, template?: ?string, project_id?: int|string|null, document_ids?: list<int|string>|null, uploads?: list<string>|null, upload_names?: array<string, string>|null}  $data
     */
    public function handle(Donation $donation, User $user, array $data, bool $asDraft = false, ?DonorCommunication $draft = null): DonorCommunication
    {
        if (! self::mayCommunicate($user)) {
            throw DonorCommunicationRefused::notAuthorised();
        }

        if ($draft !== null) {
            if ((int) $draft->donation_id !== (int) $donation->getKey()) {
                throw DonorCommunicationRefused::notThisGift();
            }

            if (! $draft->isDraft()) {
                throw DonorCommunicationRefused::alreadySent();
            }
        }

        $to = trim((string) ($data['to_email'] ?? ''));

        if (! $asDraft && $to === '') {
            throw DonorCommunicationRefused::noAddress();
        }

        $project = $this->project($donation, $data['project_id'] ?? null);
        $template = array_key_exists((string) ($data['template'] ?? ''), DonorEmailTemplates::options()) ? $data['template'] : null;

        return DB::transaction(function () use ($donation, $user, $data, $asDraft, $draft, $to, $project, $template): DonorCommunication {
            $communication = $draft ?? new DonorCommunication(['donation_id' => $donation->getKey()]);

            $communication->fill([
                'project_id' => $project?->getKey(),
                'user_id' => $user->getKey(),
                'kind' => DonorCommunication::KIND_EMAIL_SENT,
                'template' => $template,
                'status' => $asDraft ? DonorCommunication::STATUS_DRAFT : DonorCommunication::STATUS_SENT,
                'to_email' => $to !== '' ? $to : null,
                'subject' => $data['subject'] ?? null,
                'body' => $data['body'] ?? null,
                'attachments' => $this->attachments($project, $data) ?: null,
                'occurred_at' => now(),
            ])->save();

            if ($asDraft) {
                return $communication;
            }

            // Inside the transaction: a refusal from the mail server undoes the record.
            Mail::to($to)->send(new DonorUpdateMail($communication->setRelation('donation', $donation)));

            if (($status = DonorEmailTemplates::statusAfterSending($template)) !== null) {
                $donation->forceFill(['communication_status' => $status])->save();
            }

            return $communication;
        });
    }

    public static function mayCommunicate(?User $user): bool
    {
        $role = $user?->role;

        return $role !== null && ($role === UserRole::DonorCare || $role->managesProjects());
    }

    private function project(Donation $donation, int|string|null $id): ?Project
    {
        if (blank($id)) {
            return null;
        }

        return $donation->projects()->find($id) ?? throw DonorCommunicationRefused::notThisGift();
    }

    /**
     * The project's documents chosen to go with the email, and any files
     * added for this email alone. A linked document goes as its link.
     *
     * @return list<array{name: string, path?: string, url?: string, document_id?: int}>
     */
    private function attachments(?Project $project, array $data): array
    {
        $ids = collect($data['document_ids'] ?? [])->filter()->map(fn ($id): int => (int) $id)->unique();
        $files = [];

        if ($ids->isNotEmpty()) {
            $documents = $project === null
                ? collect()
                : ProjectDocument::where('project_id', $project->getKey())->whereKey($ids->all())->get();

            if ($documents->count() !== $ids->count()) {
                throw DonorCommunicationRefused::notThisGift();
            }

            foreach ($documents as $document) {
                $files[] = $document->source === ProjectDocument::SOURCE_UPLOAD && $document->file_path
                    ? ['name' => $this->fileName($document->title, $document->file_path), 'path' => $document->file_path, 'document_id' => $document->getKey()]
                    : ['name' => $document->title, 'url' => (string) $document->url, 'document_id' => $document->getKey()];
            }
        }

        $names = $data['upload_names'] ?? [];

        foreach (array_filter($data['uploads'] ?? []) as $path) {
            $files[] = ['name' => $names[$path] ?? basename($path), 'path' => $path];
        }

        return $files;
    }

    /** The document's title, with the stored file's extension so it opens. */
    private function fileName(string $title, string $path): string
    {
        $extension = pathinfo($path, PATHINFO_EXTENSION);

        return $extension !== '' && ! str_ends_with(strtolower($title), '.'.strtolower($extension))
            ? $title.'.'.$extension
            : $title;
    }
}
