<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Log;

class VerifyEmailNotification extends VerifyEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 30;

    public bool $deleteWhenMissingModels = true;

    public function __construct()
    {
        $this->onQueue('emails');
        $this->afterCommit();
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [5, 15, 60, 180];
    }

    protected function buildMailMessage($url): MailMessage
    {
        return (new MailMessage)
            ->subject('Verifica tu correo electrónico — WeCar')
            ->greeting('¡Hola!')
            ->line('Gracias por registrarte en WeCar. Haz clic en el siguiente botón para verificar tu dirección de correo electrónico y activar todas las funciones de tu cuenta.')
            ->action('Verificar mi correo', $url)
            ->line('Si no creaste una cuenta en WeCar, puedes ignorar este mensaje.')
            ->salutation('Saludos, el equipo de WeCar');
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('Email verification notification failed after retries', [
            'message' => $exception->getMessage(),
        ]);
    }
}
