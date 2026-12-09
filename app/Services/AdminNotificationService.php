<?php

namespace App\Services;

use App\Mail\AdminNewCarCreated;
use App\Mail\AdminNewUserRegistered;
use App\Mail\AdminNotificationTest;
use App\Mail\AdminPlanPurchased;
use App\Models\Agency;
use App\Models\Car;
use App\Models\Payment;
use App\Models\SiteSetting;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

class AdminNotificationService
{
    public const EVENT_USER_REGISTERED = 'user_registered';

    public const EVENT_CAR_CREATED = 'car_created';

    public const EVENT_PLAN_PURCHASED = 'plan_purchased';

    /**
     * @return array{
     *     recipients: array<int, string>,
     *     notify_user_registered: bool,
     *     user_registered_emails: array<int, string>,
     *     notify_car_created: bool,
     *     car_created_emails: array<int, string>,
     *     notify_plan_purchased: bool,
     *     plan_purchased_emails: array<int, string>
     * }
     */
    public function settings(): array
    {
        $stored = SiteSetting::get('notifications', []);
        $data = is_array($stored) ? $stored : [];

        return [
            'recipients' => $this->parseEmails($data['recipients'] ?? []),
            'notify_user_registered' => (bool) ($data['notify_user_registered'] ?? false),
            'user_registered_emails' => $this->parseEmails($data['user_registered_emails'] ?? []),
            'notify_car_created' => (bool) ($data['notify_car_created'] ?? false),
            'car_created_emails' => $this->parseEmails($data['car_created_emails'] ?? []),
            'notify_plan_purchased' => (bool) ($data['notify_plan_purchased'] ?? false),
            'plan_purchased_emails' => $this->parseEmails($data['plan_purchased_emails'] ?? []),
        ];
    }

    /**
     * Parsea una cadena (separada por comas, punto y coma o saltos de línea) o un arreglo en correos limpios.
     *
     * @return array<int, string>
     */
    public function parseEmails(mixed $raw): array
    {
        $tokens = $this->splitRawEmails($raw);
        $valid = [];

        foreach ($tokens as $email) {
            if (filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
                $valid[] = $email;
            }
        }

        return array_values(array_unique($valid));
    }

    /**
     * Devuelve los correos con formato inválido encontrados en la entrada.
     *
     * @return array<int, string>
     */
    public function invalidEmails(mixed $raw): array
    {
        $invalid = [];

        foreach ($this->splitRawEmails($raw) as $token) {
            if (filter_var($token, FILTER_VALIDATE_EMAIL) === false) {
                $invalid[] = $token;
            }
        }

        return array_values(array_unique($invalid));
    }

    /**
     * @return array<int, string>
     */
    public function recipientsFor(string $event): array
    {
        $settings = $this->settings();

        [$enabledKey, $emailsKey] = match ($event) {
            self::EVENT_USER_REGISTERED => ['notify_user_registered', 'user_registered_emails'],
            self::EVENT_CAR_CREATED => ['notify_car_created', 'car_created_emails'],
            self::EVENT_PLAN_PURCHASED => ['notify_plan_purchased', 'plan_purchased_emails'],
            default => [null, null],
        };

        if ($enabledKey === null || ! $settings[$enabledKey]) {
            return [];
        }

        $specific = $settings[$emailsKey];

        return $specific !== [] ? $specific : $settings['recipients'];
    }

    public function notifyUserRegistered(User $user, string $source = 'register', ?Agency $agency = null): void
    {
        $recipients = $this->recipientsFor(self::EVENT_USER_REGISTERED);

        if ($recipients === []) {
            return;
        }

        try {
            Mail::to($recipients)->queue(new AdminNewUserRegistered($user, $source, $agency));
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    public function notifyCarCreated(Car $car, ?User $actor = null): void
    {
        $recipients = $this->recipientsFor(self::EVENT_CAR_CREATED);

        if ($recipients === []) {
            return;
        }

        try {
            $car->loadMissing(['brand', 'model', 'version', 'status', 'owner', 'agency']);
            Mail::to($recipients)->queue(new AdminNewCarCreated($car, $actor));
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    public function notifyPlanPurchased(Subscription $subscription, ?Payment $payment = null): void
    {
        $recipients = $this->recipientsFor(self::EVENT_PLAN_PURCHASED);

        if ($recipients === []) {
            return;
        }

        try {
            $subscription->loadMissing(['user', 'plan', 'car.brand', 'car.model', 'agency']);
            Mail::to($recipients)->queue(new AdminPlanPurchased($subscription, $payment));
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Envía un correo de prueba inmediato para verificar configuración de destinatarios y servidor de correo.
     *
     * @return array<int, string>
     */
    public function sendTest(?string $recipientOverride = null, ?User $requestedBy = null): array
    {
        $recipients = filled($recipientOverride)
            ? $this->parseEmails($recipientOverride)
            : $this->allConfiguredRecipients();

        if ($recipients === []) {
            return [];
        }

        Mail::to($recipients)->send(new AdminNotificationTest($recipients, $requestedBy));

        return $recipients;
    }

    /**
     * @return array<int, string>
     */
    public function allConfiguredRecipients(): array
    {
        $settings = $this->settings();

        return array_values(array_unique([
            ...$settings['recipients'],
            ...$settings['user_registered_emails'],
            ...$settings['car_created_emails'],
            ...$settings['plan_purchased_emails'],
        ]));
    }

    /**
     * @return array{mailer: string, from_address: string, from_name: string}
     */
    public function mailStatus(): array
    {
        return [
            'mailer' => (string) config('mail.default', 'log'),
            'from_address' => (string) config('mail.from.address', ''),
            'from_name' => (string) config('mail.from.name', config('app.name', 'WeCar')),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function splitRawEmails(mixed $raw): array
    {
        $items = [];

        if (is_string($raw)) {
            $items = preg_split('/[\s,;]+/u', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        } elseif (is_array($raw)) {
            foreach ($raw as $entry) {
                if (is_string($entry)) {
                    $split = preg_split('/[\s,;]+/u', $entry, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                    $items = [...$items, ...$split];
                }
            }
        }

        return array_values(array_filter(
            array_map(static fn (string $value): string => mb_strtolower(trim($value)), $items),
            static fn (string $value): bool => $value !== '',
        ));
    }
}
