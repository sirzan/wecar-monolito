<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use App\Services\AdminNotificationService;
use App\Services\Certifications\CertificationConfig;
use App\Services\PaymentMethodsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SettingController extends Controller
{
    public function __construct(
        private readonly CertificationConfig $certifications,
        private readonly PaymentMethodsService $paymentMethods,
        private readonly AdminNotificationService $adminNotifications,
    ) {}

    private const KEYS = [
        'payments', 'notifications', 'contact_info', 'about_page', 'footer_config',
        'warranty_config', 'privacy_policy', 'terms_conditions', 'certification_config',
    ];

    public function index(): Response
    {
        $settings = [];

        foreach (self::KEYS as $key) {
            $settings[$key] = match ($key) {
                'certification_config' => $this->certifications->settings(),
                'notifications' => $this->adminNotifications->settings(),
                default => SiteSetting::get($key, []),
            };
        }

        $paymentSettings = is_array($settings['payments'] ?? null) ? $settings['payments'] : [];

        return Inertia::render('Admin/Settings', [
            'settings' => $settings,
            'keys' => self::KEYS,
            'paymentStatus' => $this->paymentMethods->adminStatus($paymentSettings),
            'mailStatus' => $this->adminNotifications->mailStatus(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'key' => ['required', Rule::in(self::KEYS)],
            'value' => ['required', 'array'],
        ]);

        if ($validated['key'] === 'payments') {
            $payments = $validated['value'];

            if (filled($payments['spei_clabe'] ?? null)
                && preg_match('/^\d{18}$/', (string) $payments['spei_clabe']) !== 1) {
                throw ValidationException::withMessages([
                    'value.spei_clabe' => 'La CLABE SPEI debe contener exactamente 18 dígitos.',
                ]);
            }
        }

        if ($validated['key'] === 'certification_config') {
            $certifications = $validated['value'];

            if (filled($certifications['whatsapp'] ?? null)
                && preg_match('/^[0-9+()\-\s]{10,20}$/', (string) $certifications['whatsapp']) !== 1) {
                throw ValidationException::withMessages([
                    'value.whatsapp' => 'Ingresa un WhatsApp válido de 10 a 15 dígitos.',
                ]);
            }

            $message = $certifications['whatsapp_message'] ?? null;

            if (is_string($message) && mb_strlen($message) > 1000) {
                throw ValidationException::withMessages([
                    'value.whatsapp_message' => 'El mensaje de confirmación no puede exceder 1000 caracteres.',
                ]);
            }
        }

        if ($validated['key'] === 'notifications') {
            $raw = $validated['value'];
            $emailFields = [
                'recipients' => 'correos destinatarios generales',
                'user_registered_emails' => 'correos para nuevos usuarios',
                'car_created_emails' => 'correos para nuevos autos',
                'plan_purchased_emails' => 'correos para planes adquiridos',
            ];

            $errors = [];

            foreach ($emailFields as $field => $label) {
                $invalid = $this->adminNotifications->invalidEmails($raw[$field] ?? []);

                if ($invalid !== []) {
                    $errors["value.{$field}"] = 'Los siguientes '.$label.' no son válidos: '.implode(', ', $invalid);
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $validated['value'] = [
                'recipients' => $this->adminNotifications->parseEmails($raw['recipients'] ?? []),
                'notify_user_registered' => filter_var($raw['notify_user_registered'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'user_registered_emails' => $this->adminNotifications->parseEmails($raw['user_registered_emails'] ?? []),
                'notify_car_created' => filter_var($raw['notify_car_created'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'car_created_emails' => $this->adminNotifications->parseEmails($raw['car_created_emails'] ?? []),
                'notify_plan_purchased' => filter_var($raw['notify_plan_purchased'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'plan_purchased_emails' => $this->adminNotifications->parseEmails($raw['plan_purchased_emails'] ?? []),
            ];
        }

        SiteSetting::put($validated['key'], $validated['value'], $request->user()->getKey());

        return back()->with('success', 'Configuración guardada.');
    }

    public function sendTestNotification(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        try {
            $sentTo = $this->adminNotifications->sendTest(
                $validated['email'] ?? null,
                $request->user(),
            );
        } catch (\Throwable $exception) {
            report($exception);

            return back()->with('error', 'No se pudo enviar el correo de prueba: '.$exception->getMessage());
        }

        if ($sentTo === []) {
            return back()->with('error', 'Configura y guarda al menos un correo destinatario (o ingresa uno de prueba) antes de enviar.');
        }

        return back()->with('success', 'Correo de prueba enviado a: '.implode(', ', $sentTo));
    }
}
