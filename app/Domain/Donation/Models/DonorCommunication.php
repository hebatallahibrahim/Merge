<?php

declare(strict_types=1);

namespace App\Domain\Donation\Models;

use App\Domain\Project\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry in a donor's communication history: an email sent from the
 * system, an email the donor sent back, a follow-up note or an update.
 */
class DonorCommunication extends Model
{
    public const EMAIL_SENT = 'email_sent';

    public const EMAIL_RECEIVED = 'email_received';

    public const NOTE = 'note';

    public const UPDATE_SENT = 'update_sent';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'attachments' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    /** @return array<string, string> */
    public static function kinds(): array
    {
        return [
            self::EMAIL_SENT => 'Email sent',
            self::EMAIL_RECEIVED => 'Email received',
            self::NOTE => 'Follow-up note',
            self::UPDATE_SENT => 'Project update sent',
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
}
