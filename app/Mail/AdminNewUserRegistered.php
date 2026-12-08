<?php

namespace App\Mail;

use App\Models\Agency;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdminNewUserRegistered extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public string $source = 'register',
        public ?Agency $agency = null,
    ) {
        $this->onQueue('emails');
    }

    public function envelope(): Envelope
    {
        $prefix = $this->agency ? 'Nueva agencia registrada' : 'Nuevo usuario registrado';

        return new Envelope(
            subject: "{$prefix} — {$this->user->name}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.admin-new-user-registered',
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
