<?php

namespace App\Mail;

use App\Models\Car;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdminNewCarCreated extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Car $car,
        public ?User $actor = null,
    ) {
        $this->onQueue('emails');
    }

    public function envelope(): Envelope
    {
        $title = trim(implode(' ', array_filter([
            $this->car->brand?->name,
            $this->car->model?->name,
            $this->car->year,
        ]))) ?: 'Vehículo';

        return new Envelope(
            subject: "Nuevo auto creado — {$title}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.admin-new-car-created',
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
