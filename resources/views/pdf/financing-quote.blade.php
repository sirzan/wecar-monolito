<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Cotización de financiamiento {{ $quote['folio'] }}</title>
    <style>
        * { box-sizing: border-box; }
        @page { margin: 0; }
        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 10px;
            color: #111827;
            margin: 0;
            padding: 30px 38px 26px;
        }
        table { border-collapse: collapse; width: 100%; }
        .muted { color: #6b7280; }
        .orange { color: #f97316; }
        .page-break { page-break-before: always; }

        .top td { vertical-align: top; }
        .brand { width: 58%; }
        .brand-logo { height: 44px; }
        .brand-tagline {
            display: inline-block;
            margin-left: 14px;
            padding-left: 14px;
            border-left: 1px solid #d1d5db;
            color: #6b7280;
            font-size: 11px;
            line-height: 44px;
            vertical-align: top;
        }
        .meta { width: 42%; font-size: 10px; }
        .meta td { padding: 2px 0; }
        .meta .label { color: #6b7280; padding-right: 14px; }
        .meta .value { font-weight: bold; text-align: right; }
        .rule { border-top: 1px solid #e5e7eb; margin-top: 12px; }

        .hero { margin-top: 26px; }
        .hero td { vertical-align: middle; }
        .eyebrow { color: #6b7280; font-size: 9px; letter-spacing: 4px; text-transform: uppercase; }
        .title { margin: 6px 0 2px; font-size: 36px; line-height: 1.05; font-weight: bold; color: #111827; }
        .subtitle { margin: 0; color: #4b5563; font-size: 12px; }
        .title-accent { width: 52px; border-top: 2px solid #f97316; margin-top: 10px; }
        .hero-car { text-align: right; }
        .hero-car img { max-height: 108px; }

        .section { margin-top: 22px; }
        .section-head td { vertical-align: bottom; padding-bottom: 6px; border-bottom: 1px solid #e5e7eb; }
        .section-title { font-size: 15px; font-weight: bold; color: #111827; }
        .section-title .num { color: #f97316; }
        .section-note { text-align: right; color: #4b5563; font-size: 9px; line-height: 1.4; }

        .summary { margin-top: 10px; }
        .summary td {
            width: 33.33%;
            border: 1px solid #e5e7eb;
            padding: 10px 12px;
            vertical-align: top;
        }
        .summary .label { color: #6b7280; font-size: 10px; }
        .summary .value { margin-top: 3px; color: #111827; font-size: 17px; font-weight: bold; }
        .summary .value.orange { color: #f97316; }
        .summary .hint { margin-top: 2px; color: #6b7280; font-size: 9px; }

        .data { margin-top: 8px; }
        .data td { border: 1px solid #e5e7eb; padding: 7px 10px; }
        .data .label { width: 55%; background: #f8fafc; color: #4b5563; }
        .data .value { font-weight: bold; }

        .vehicle { margin-top: 8px; }
        .vehicle td { border: 1px solid #e5e7eb; padding: 7px 9px; }
        .vehicle .label { width: 17%; background: #f8fafc; color: #4b5563; }
        .vehicle .value { width: 33%; font-weight: bold; }

        .steps { margin-top: 12px; }
        .steps td { width: 25%; vertical-align: top; padding-right: 12px; }
        .step-title { font-weight: bold; font-size: 10px; }
        .step-title .num { color: #f97316; }
        .step-desc { margin-top: 2px; color: #6b7280; font-size: 9px; line-height: 1.45; }

        .note {
            margin-top: 10px;
            background: #f8fafc;
            border-left: 3px solid #f97316;
            padding: 12px 14px;
            color: #4b5563;
            font-size: 9.5px;
            line-height: 1.55;
        }
        .note .icon { color: #f97316; font-weight: bold; margin-right: 6px; }

        .footer { margin-top: 24px; border-top: 1px solid #e5e7eb; padding-top: 12px; }
        .footer td { vertical-align: bottom; }
        .footer .label { color: #6b7280; font-size: 9px; }
        .footer .value { font-weight: bold; font-size: 10px; }
        .footer-brand { text-align: right; }
        .footer-brand img { height: 34px; }
        .footer-brand p { margin: 4px 0 0; color: #6b7280; font-size: 8px; }

        .exp-head td { vertical-align: bottom; }
        .exp-title { font-size: 22px; font-weight: bold; }
        .exp-meta { text-align: right; color: #6b7280; font-size: 9px; }
        .exp-meta strong { color: #111827; }
    </style>
</head>
<body>
@php
    $money = fn ($value) => $value === null ? '—' : '$'.number_format((float) $value, 0, '.', ',');
    $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->format('d/m/Y') : '—';
    $applicant = $quote['applicant'] ?? [];
    $profile = $quote['profile'] ?? [];
    $documents = $quote['documents'] ?? [];
@endphp

{{-- ══════════════ PÁGINA 1 — COTIZACIÓN ══════════════ --}}
<table class="top">
    <tr>
        <td class="brand">
            @if ($logo)
                <img src="{{ $logo }}" alt="WeCar" class="brand-logo">
            @endif
            <span class="brand-tagline">Drive and dreams</span>
        </td>
        <td class="meta">
            <table>
                <tr>
                    <td class="label">Folio de cotización:</td>
                    <td class="value">{{ $quote['folio'] }}</td>
                </tr>
                <tr>
                    <td class="label">Fecha de emisión:</td>
                    <td class="value">{{ $date($quote['issued_at'] ?? null) }}</td>
                </tr>
                <tr>
                    <td class="label">Vigencia:</td>
                    <td class="value">{{ $date($quote['valid_until'] ?? null) }}</td>
                </tr>
            </table>
        </td>
    </tr>
</table>
<div class="rule"></div>

<table class="hero">
    <tr>
        <td>
            <p class="eyebrow">Cotización de</p>
            <h1 class="title">Financiamiento</h1>
            <p class="subtitle">Financiera seleccionada: <strong>{{ $quote['financiera'] ?? 'Por definir' }}</strong></p>
            <div class="title-accent"></div>
        </td>
        <td class="hero-car">
            @if ($carImage)
                <img src="{{ $carImage }}" alt="Auto">
            @endif
        </td>
    </tr>
</table>

<div class="section">
    <table class="section-head">
        <tr>
            <td>
                <span class="section-title"><span class="num">01.</span> Resumen financiero</span>
            </td>
            <td class="section-note">
                Estos valores corresponden a una simulación con base<br>en la información proporcionada.
            </td>
        </tr>
    </table>

    <table class="summary">
        <tr>
            <td>
                <div class="label">Precio del auto</div>
                <div class="value">{{ $money($quote['price'] ?? null) }}</div>
            </td>
            <td>
                <div class="label">Enganche</div>
                <div class="value">{{ $money($quote['down_payment'] ?? null) }}</div>
                @if (! empty($quote['down_payment_percent']))
                    <div class="hint">{{ rtrim(rtrim(number_format((float) $quote['down_payment_percent'], 1, '.', ''), '0'), '.') }}% del precio</div>
                @endif
            </td>
            <td>
                <div class="label">Plazo</div>
                <div class="value">{{ $quote['term_months'] ?? '—' }} meses</div>
            </td>
        </tr>
        <tr>
            <td>
                <div class="label">Mensualidad estimada</div>
                <div class="value orange">{{ $money($quote['monthly_payment'] ?? null) }}</div>
            </td>
            <td>
                <div class="label">Monto a financiar</div>
                <div class="value">{{ $money($quote['financed_amount'] ?? null) }}</div>
            </td>
            <td>
                <div class="label">Tasa desde</div>
                <div class="value">{{ $quote['rate'] !== null ? rtrim(rtrim(number_format((float) $quote['rate'], 2, '.', ''), '0'), '.').'%' : '—' }} anual</div>
            </td>
        </tr>
    </table>
</div>

<div class="section">
    <table class="section-head">
        <tr>
            <td><span class="section-title"><span class="num">02.</span> Perfil del solicitante</span></td>
        </tr>
    </table>
    <table class="data">
        @if (! empty($profile['ingreso_mensual']))
            <tr>
                <td class="label">Ingreso mensual neto (MXN)</td>
                <td class="value">{{ $money($profile['ingreso_mensual']) }}</td>
            </tr>
        @endif
        @if (! empty($profile['antiguedad']))
            <tr>
                <td class="label">Antigüedad laboral</td>
                <td class="value">{{ $profile['antiguedad'] }}</td>
            </tr>
        @endif
        @if (! empty($profile['bureau']))
            <tr>
                <td class="label">Estado en buró de crédito</td>
                <td class="value">{{ $profile['bureau'] }}</td>
            </tr>
        @endif
    </table>
</div>

<div class="section">
    <table class="section-head">
        <tr>
            <td><span class="section-title"><span class="num">03.</span> Datos del vehículo</span></td>
        </tr>
    </table>
    <table class="vehicle">
        <tr>
            <td class="label">Marca</td>
            <td class="value">{{ $quote['car']['brand'] ?? '—' }}</td>
            <td class="label">Modelo</td>
            <td class="value">{{ $quote['car']['model'] ?? '—' }}</td>
        </tr>
        <tr>
            <td class="label">Versión</td>
            <td class="value">{{ $quote['car']['version'] ?? 'No especificada' }}</td>
            <td class="label">Año</td>
            <td class="value">{{ $quote['car']['year'] ?? '—' }}</td>
        </tr>
    </table>
</div>

<div class="section">
    <table class="section-head">
        <tr>
            <td><span class="section-title"><span class="num">04.</span> Pasos de financiamiento</span></td>
        </tr>
    </table>
    <table class="steps">
        <tr>
            <td>
                <div class="step-title"><span class="num">1.</span> Envía tu solicitud</div>
                <div class="step-desc">Completa tus datos y documentos.</div>
            </td>
            <td>
                <div class="step-title"><span class="num">2.</span> Análisis de crédito</div>
                <div class="step-desc">La financiera evalúa tu perfil.</div>
            </td>
            <td>
                <div class="step-title"><span class="num">3.</span> Aprobación y firma</div>
                <div class="step-desc">Recibes la oferta y firmas contrato.</div>
            </td>
            <td>
                <div class="step-title"><span class="num">4.</span> Entrega del auto</div>
                <div class="step-desc">Recibe tu vehículo y llévatelo.</div>
            </td>
        </tr>
    </table>
</div>

<div class="section">
    <table class="section-head">
        <tr>
            <td><span class="section-title"><span class="num">05.</span> Observaciones</span></td>
        </tr>
    </table>
    <div class="note">
        <span class="icon">i</span>
        Esta cotización es una simulación informativa, basada en los datos proporcionados y sujeta a validación y aprobación
        por parte de las instituciones financieras. Los términos y condiciones finales pueden variar de acuerdo con el
        resultado del análisis de crédito, políticas de la financiera y documentación requerida.
    </div>
</div>

<table class="footer">
    <tr>
        <td style="width: 30%;">
            <div class="label">WhatsApp</div>
            <div class="value">{{ $contactWhatsapp }}</div>
        </td>
        <td style="width: 40%;">
            <div class="label">Correo</div>
            <div class="value">{{ $contactEmail }}</div>
        </td>
        <td class="footer-brand">
            @if ($logo)
                <img src="{{ $logo }}" alt="WeCar">
            @endif
            <p>Tu próximo auto, más cerca.</p>
        </td>
    </tr>
</table>

{{-- ══════════════ PÁGINA 2 — EXPEDIENTE ══════════════ --}}
@if ($quote['show_expediente'] ?? false)
    <div class="page-break"></div>

    <table class="exp-head">
        <tr>
            <td><span class="exp-title">Expediente de solicitud</span></td>
            <td class="exp-meta">
                Folio <strong>{{ $quote['folio'] }}</strong> · {{ $date($quote['issued_at'] ?? null) }}
            </td>
        </tr>
    </table>

    <div class="section">
        <table class="section-head">
            <tr>
                <td><span class="section-title"><span class="num">06.</span> Financiera seleccionada</span></td>
            </tr>
        </table>
        <table class="data">
            <tr><td class="label">Institución</td><td class="value">{{ $quote['financiera'] ?? '—' }}</td></tr>
            <tr><td class="label">Tasa anual estimada</td><td class="value">{{ $quote['rate'] !== null ? rtrim(rtrim(number_format((float) $quote['rate'], 2, '.', ''), '0'), '.').'%' : '—' }}</td></tr>
            @if ($quote['cat'] !== null)
                <tr><td class="label">CAT estimado</td><td class="value">{{ rtrim(rtrim(number_format((float) $quote['cat'], 2, '.', ''), '0'), '.').'%' }}</td></tr>
            @endif
            <tr><td class="label">Mensualidad estimada</td><td class="value">{{ $money($quote['monthly_payment'] ?? null) }}</td></tr>
            <tr><td class="label">Monto a financiar</td><td class="value">{{ $money($quote['financed_amount'] ?? null) }}</td></tr>
            <tr><td class="label">Plazo</td><td class="value">{{ $quote['term_months'] ?? '—' }} meses</td></tr>
            <tr><td class="label">Cargo por servicio (desde 2.5%)</td><td class="value">{{ $money($quote['service_fee'] ?? null) }}</td></tr>
            <tr><td class="label">Total estimado a pagar</td><td class="value">{{ $money($quote['total_to_pay'] ?? null) }}</td></tr>
        </table>
    </div>

    <div class="section">
        <table class="section-head">
            <tr>
                <td><span class="section-title"><span class="num">07.</span> Datos del solicitante</span></td>
            </tr>
        </table>
        <table class="data">
            @if (! empty($applicant['full_name']))
                <tr><td class="label">Nombre completo</td><td class="value">{{ $applicant['full_name'] }}</td></tr>
            @endif
            @if (! empty($applicant['rfc']) || ! empty($applicant['curp']))
                <tr>
                    <td class="label">RFC / CURP</td>
                    <td class="value">{{ $applicant['rfc'] ?? '—' }} / {{ $applicant['curp'] ?? '—' }}</td>
                </tr>
            @endif
            @if (! empty($applicant['phone']))
                <tr><td class="label">Teléfono</td><td class="value">{{ $applicant['phone'] }}</td></tr>
            @endif
            @if (! empty($applicant['email']))
                <tr><td class="label">Correo electrónico</td><td class="value">{{ $applicant['email'] }}</td></tr>
            @endif
            @if (! empty($applicant['address']))
                <tr><td class="label">Domicilio</td><td class="value">{{ $applicant['address'] }}</td></tr>
            @endif
            @if (! empty($applicant['empresa']))
                <tr><td class="label">Empresa / Empleo</td><td class="value">{{ $applicant['empresa'] }}</td></tr>
            @endif
            @if (! empty($applicant['ingreso_mensual']))
                <tr><td class="label">Ingreso mensual comprobable</td><td class="value">{{ $money($applicant['ingreso_mensual']) }} MXN</td></tr>
            @endif
            @if (! empty($applicant['banco']))
                <tr><td class="label">Banco receptor de nómina</td><td class="value">{{ $applicant['banco'] }}</td></tr>
            @endif
        </table>
    </div>

    <div class="section">
        <table class="section-head">
            <tr>
                <td><span class="section-title"><span class="num">08.</span> Documentos</span></td>
            </tr>
        </table>
        <table class="data">
            @foreach ($documents as $document)
                <tr>
                    <td class="label">{{ $document['label'] }}</td>
                    <td class="value">{{ $document['status'] }}</td>
                </tr>
            @endforeach
        </table>
    </div>
@endif
</body>
</html>
