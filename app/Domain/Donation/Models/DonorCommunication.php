<?php

declare(strict_types=1);

namespace App\Domain\Donation\Models;

use App\Domain\Project\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry in a donor's communication history: an email sent from here
 * (or a draft of one), an email the donor sent back, a call or a note.
 */
class DonorCommunication extends Model
{
    public const KIND_EMAIL_SENT = 'email_sent';

    public const KIND_EMAIL_RECEIVED = 'email_received';

    public const KIND_PHONE_CALL = 'phone_call';

    public const KIND_NOTE = 'note';

    /** Operations asking Donor Care to get a detail from the donor (AskDonorCare). */
    public const KIND_CLARIFICATION_REQUEST = 'clarification_request';

    /** What Donor Care can record by hand; sent emails are recorded by sending. */
    public const MANUAL_KINDS = [
        self::KIND_NOTE => 'Follow-up note',
        self::KIND_EMAIL_RECEIVED => 'Email received',
        self::KIND_PHONE_CALL => 'Phone call',
    ];

    public const STATUS_SENT = 'sent';

    public const STATUS_DRAFT = 'draft';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'attachments' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function donation(): BelongsTo
    {
        return $this->belongsTo(Donation::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function kindLabel(): string
    {
        return match ($this->kind) {
            self::KIND_EMAIL_SENT => $this->isDraft() ? 'Email draft' : 'Email sent',
            self::KIND_CLARIFICATION_REQUEST => 'Asked by Operations',
            default => self::MANUAL_KINDS[$this->kind] ?? ucfirst(str_replace('_', ' ', (string) $this->kind)),
        };
    }
}
