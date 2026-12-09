<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Nuevo plan adquirido</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; background: #f8f5f2; padding: 24px; color: #111827;">
    @php
        $planName = $subscription->plan?->name ?? 'Plan WeCar';
        $kindLabels = [
            'publication' => 'Plan de publicación',
            'agency' => 'Plan de agencia',
            'membership' => 'Membresía',
            'tokens' => 'Paquete de tokens',
        ];
        $kindLabel = $kindLabels[$subscription->kind] ?? ucfirst((string) $subscription->kind);
        $amount = $payment ? (float) $payment->amount : (float) $subscription->amount;
        $methodLabels = [
            'stripe' => 'Stripe (Tarjeta)',
            'mercadopago' => 'Mercado Pago',
            'paypal' => 'PayPal',
            'spei' => 'Transferencia SPEI',
        ];
        $method = $payment?->provider ?? $subscription->payment_method;
        $methodLabel = $method ? ($methodLabels[$method] ?? ucfirst((string) $method)) : ($amount <= 0 ? 'Plan gratuito' : 'No especificado');
        $carLabel = $subscription->car
            ? trim(implode(' ', array_filter([$subscription->car->brand?->name, $subscription->car->model?->name, $subscription->car->year])))
            : null;
    @endphp
    <div style="max-width: 620px; margin: 0 auto; background: #ffffff; border-radius: 16px; padding: 28px; border: 1px solid #eee7e0;">
        <p style="margin: 0 0 8px; font-size: 12px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: #ff5a1f;">
            Notificación WeCar Admin
        </p>
        <h1 style="font-size: 22px; margin: 0 0 16px; color: #0f172a;">Nuevo plan adquirido</h1>

        <p style="margin: 0 0 8px;"><strong>Plan:</strong> {{ $planName }} ({{ $kindLabel }})</p>
        <p style="margin: 0 0 8px;"><strong>Monto:</strong> {{ $amount > 0 ? '$'.number_format($amount, 2, '.', ',').' '.($payment?->currency ?? 'MXN') : 'Gratis ($0.00 MXN)' }}</p>
        <p style="margin: 0 0 8px;"><strong>Método:</strong> {{ $methodLabel }}</p>
        @if ($payment?->provider_reference)
            <p style="margin: 0 0 8px;"><strong>Referencia:</strong> {{ $payment->provider_reference }}</p>
        @endif
        @if ($subscription->user)
            <p style="margin: 0 0 8px;"><strong>Cliente:</strong> {{ $subscription->user->name }} ({{ $subscription->user->email }})</p>
        @endif
        @if ($subscription->agency)
            <p style="margin: 0 0 8px;"><strong>Agencia:</strong> {{ $subscription->agency->name }}</p>
        @endif
        @if ($carLabel)
            <p style="margin: 0 0 8px;"><strong>Auto asociado:</strong> {{ $carLabel }}</p>
        @endif
        @if ($subscription->ends_at)
            <p style="margin: 0 0 8px;"><strong>Vigencia hasta:</strong> {{ $subscription->ends_at->format('d/m/Y') }}</p>
        @endif
        <p style="margin: 0 0 8px;"><strong>Fecha:</strong> {{ ($payment?->paid_at ?? now())->format('d/m/Y H:i') }}</p>

        <div style="margin-top: 22px;">
            <a href="{{ route('admin.payments') }}" style="display: inline-block; background: #ff5a1f; color: #ffffff; text-decoration: none; font-weight: 600; font-size: 14px; padding: 10px 18px; border-radius: 10px;">
                Ver pagos en el panel
            </a>
        </div>

        <p style="margin-top: 24px; font-size: 13px; color: #6b7280;">
            Puedes administrar los correos destinatarios desde Panel Admin &rarr; Configuración &rarr; Notificaciones.
        </p>
    </div>
</body>
</html>
