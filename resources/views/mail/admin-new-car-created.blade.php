<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Nuevo auto creado</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; background: #f8f5f2; padding: 24px; color: #111827;">
    @php
        $title = trim(implode(' ', array_filter([
            $car->brand?->name,
            $car->model?->name,
            $car->version?->name,
            $car->year,
        ]))) ?: 'Vehículo';
        $owner = $actor ?? $car->owner;
    @endphp
    <div style="max-width: 620px; margin: 0 auto; background: #ffffff; border-radius: 16px; padding: 28px; border: 1px solid #eee7e0;">
        <p style="margin: 0 0 8px; font-size: 12px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: #ff5a1f;">
            Notificación WeCar Admin
        </p>
        <h1 style="font-size: 22px; margin: 0 0 16px; color: #0f172a;">Nuevo auto creado</h1>

        <p style="margin: 0 0 8px;"><strong>Vehículo:</strong> {{ $title }}</p>
        <p style="margin: 0 0 8px;"><strong>Precio:</strong> ${{ number_format((float) $car->price, 0, '.', ',') }} MXN</p>
        <p style="margin: 0 0 8px;"><strong>Kilometraje:</strong> {{ number_format((int) $car->km, 0, '.', ',') }} km</p>
        <p style="margin: 0 0 8px;"><strong>Ubicación:</strong> {{ trim(implode(', ', array_filter([$car->city, $car->state]))) ?: 'No especificada' }}</p>
        <p style="margin: 0 0 8px;"><strong>Estado:</strong> {{ $car->status?->label ?? $car->status?->name ?? 'Publicado' }}</p>
        <p style="margin: 0 0 8px;"><strong>Plan:</strong> {{ $car->plan ?: 'Sin plan asignado' }}</p>
        @if ($car->agency)
            <p style="margin: 0 0 8px;"><strong>Agencia:</strong> {{ $car->agency->name }}</p>
        @endif
        @if ($owner)
            <p style="margin: 0 0 8px;"><strong>Publicado por:</strong> {{ $owner->name }} ({{ $owner->email }})</p>
        @endif
        <p style="margin: 0 0 8px;"><strong>Fecha:</strong> {{ ($car->created_at ?? now())->format('d/m/Y H:i') }}</p>

        <div style="margin-top: 22px;">
            <a href="{{ route('admin.cars') }}" style="display: inline-block; background: #ff5a1f; color: #ffffff; text-decoration: none; font-weight: 600; font-size: 14px; padding: 10px 18px; border-radius: 10px; margin-right: 8px;">
                Gestionar en Admin
            </a>
            <a href="{{ route('autos.show', $car->slug) }}" style="display: inline-block; background: #0f172a; color: #ffffff; text-decoration: none; font-weight: 600; font-size: 14px; padding: 10px 18px; border-radius: 10px;">
                Ver ficha del auto
            </a>
        </div>

        <p style="margin-top: 24px; font-size: 13px; color: #6b7280;">
            Puedes administrar los correos destinatarios desde Panel Admin &rarr; Configuración &rarr; Notificaciones.
        </p>
    </div>
</body>
</html>
