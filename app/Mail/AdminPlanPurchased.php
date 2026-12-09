<?php

namespace App\Mail;

use App\Models\Payment;
use App\Models\Subscription;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdminPlanPurchased extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Subscription $subscription,
        public ?Payment $payment = null,
    ) {
        $this->onQueue('emails');
    }

    public function envelope(): Envelope
    {
        $planName = $this->subscription->plan?->name ?? 'Plan WeCar';
        $userName = $this->subscription->user?->name ?? 'Usuario';

        return new Envelope(
            subject: "Nuevo plan adquirido — {$planName} ({$userName})",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.admin-plan-purchased',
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
