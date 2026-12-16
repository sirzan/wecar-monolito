<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdminNotificationTest extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<int, string>  $recipients
     */
    public function __construct(
        public array $recipients,
        public ?User $requestedBy = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Prueba de notificaciones administrativas — WeCar',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.admin-notification-test',
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
