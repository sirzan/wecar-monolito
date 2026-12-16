<?php

use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

it('queues email verification notification on the emails queue with retries on registration', function () {
    $this->seed();
    Notification::fake();

    $this->post('/register', [
        'name' => 'Sofía Verificación',
        'email' => 'sofia.verify@example.com',
        'phone' => '8112345678',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'terms' => true,
    ])->assertRedirect();

    $user = User::query()->where('email', 'sofia.verify@example.com')->firstOrFail();

    Notification::assertSentTo(
        $user,
        VerifyEmailNotification::class,
        function (VerifyEmailNotification $notification) use ($user): bool {
            $mail = $notification->toMail($user);

            return $notification instanceof ShouldQueue
                && $notification->queue === 'emails'
                && $notification->tries >= 5
                && $notification->afterCommit === true
                && str_contains((string) $mail->subject, 'Verifica tu correo');
        },
    );
});

it('queues email verification notification when resending from the notice page', function () {
    Notification::fake();

    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->post('/email/verification-notification')
        ->assertRedirect();

    Notification::assertSentTo($user, VerifyEmailNotification::class);
});
