<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Nuevo usuario registrado</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; background: #f8f5f2; padding: 24px; color: #111827;">
    <div style="max-width: 620px; margin: 0 auto; background: #ffffff; border-radius: 16px; padding: 28px; border: 1px solid #eee7e0;">
        <p style="margin: 0 0 8px; font-size: 12px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: #ff5a1f;">
            Notificación WeCar Admin
        </p>
        <h1 style="font-size: 22px; margin: 0 0 16px; color: #0f172a;">
            {{ $agency ? 'Nueva agencia registrada' : 'Nuevo usuario registrado' }}
        </h1>

        <p style="margin: 0 0 8px;"><strong>Nombre:</strong> {{ $user->name }}</p>
        <p style="margin: 0 0 8px;"><strong>Correo:</strong> {{ $user->email }}</p>
        <p style="margin: 0 0 8px;"><strong>Teléfono:</strong> {{ $user->phone ?: 'No proporcionado' }}</p>
        <p style="margin: 0 0 8px;"><strong>Tipo de cuenta:</strong> {{ $agency ? 'Agencia' : 'Particular' }}</p>
        @if ($agency)
            <p style="margin: 0 0 8px;"><strong>Agencia:</strong> {{ $agency->name }}</p>
        @endif
        <p style="margin: 0 0 8px;"><strong>Método de registro:</strong> {{ $source === 'google' ? 'Google OAuth' : 'Formulario de registro' }}</p>
        <p style="margin: 0 0 8px;"><strong>Fecha:</strong> {{ ($user->created_at ?? now())->format('d/m/Y H:i') }}</p>

        <div style="margin-top: 22px;">
            <a href="{{ route('admin.users') }}" style="display: inline-block; background: #ff5a1f; color: #ffffff; text-decoration: none; font-weight: 600; font-size: 14px; padding: 10px 18px; border-radius: 10px;">
                Ver usuarios en el panel
            </a>
        </div>

        <p style="margin-top: 24px; font-size: 13px; color: #6b7280;">
            Puedes administrar los correos destinatarios desde Panel Admin &rarr; Configuración &rarr; Notificaciones.
        </p>
    </div>
</body>
</html>
