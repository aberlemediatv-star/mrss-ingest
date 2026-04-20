<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class YoutubeScheduledExportMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $exportLabel,
        public string $fileBody,
        public string $mime,
        public string $attachmentFilename,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'YouTube-Export: '.$this->exportLabel,
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.youtube-scheduled-export',
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn (): string => $this->fileBody, $this->attachmentFilename)
                ->withMime($this->mime),
        ];
    }
}
