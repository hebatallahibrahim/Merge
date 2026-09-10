<?php

declare(strict_types=1);

namespace App\Domain\Integration\Models;

use Illuminate\Database\Eloquent\Model;

class VirtuousWebhookEvent extends Model
{
    public const PENDING = 'pending';
    public const PROCESSED = 'processed';
    public const FAILED = 'failed';
    public const IGNORED = 'ignored';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'signature_valid' => 'boolean',
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    public function markProcessed(): void
    {
        $this->forceFill([
            'processing_status' => self::PROCESSED,
            'processed_at' => now(),
            'error' => null,
        ])->save();
    }

    public function markFailed(string $error): void
    {
        $this->forceFill([
            'processing_status' => self::FAILED,
            'attempts' => $this->attempts + 1,
            'error' => $error,
        ])->save();
    }

    public function markIgnored(string $reason): void
    {
        $this->forceFill([
            'processing_status' => self::IGNORED,
            'processed_at' => now(),
            'error' => $reason,
        ])->save();
    }
}
