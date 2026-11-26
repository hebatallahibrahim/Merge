<?php

namespace App\Crs\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BackupCreatedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public string $filename;
    public string $size;
    public string $createdAt;
    public string $type;

    /**
     * Create a new message instance.
     */
    public function __construct(string $filename, string $size, string $type = 'Automatic')
    {
        $this->filename = $filename;
        $this->size = $size;
        $this->createdAt = now()->format('Y-m-d H:i:s');
        $this->type = $type;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "[Backup Success] {$this->type} Database Backup Created",
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            markdown: 'crs.emails.backup-created',
        );
    }
}