<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Prueba de notificaciones administrativas</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; background: #f8f5f2; padding: 24px; color: #111827;">
    <div style="max-width: 620px; margin: 0 auto; background: #ffffff; border-radius: 16px; padding: 28px; border: 1px solid #eee7e0;">
        <p style="margin: 0 0 8px; font-size: 12px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: #ff5a1f;">
            Notificación WeCar Admin
        </p>
        <h1 style="font-size: 22px; margin: 0 0 16px; color: #0f172a;">Correo de prueba enviado correctamente</h1>

        <p style="margin: 0 0 12px; line-height: 1.5;">
            Este es un correo de verificación enviado desde <strong>Panel Admin &rarr; Configuración &rarr; Notificaciones</strong>.
            Si estás viendo este mensaje, tu configuración de correo está funcionando correctamente.
        </p>

        <p style="margin: 0 0 8px;"><strong>Destinatarios incluidos:</strong> {{ implode(', ', $recipients) }}</p>
        @if ($requestedBy)
            <p style="margin: 0 0 8px;"><strong>Solicitado por:</strong> {{ $requestedBy->name }} ({{ $requestedBy->email }})</p>
        @endif
        <p style="margin: 0 0 8px;"><strong>Fecha:</strong> {{ now()->format('d/m/Y H:i') }}</p>
    </div>
</body>
</html>
