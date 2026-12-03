<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Próximos pagos de cuentas por pagar</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #1e293b; margin: 0; }
        h1 { font-size: 19px; margin: 0; color: #0f172a; }
        p { margin: 0; }
        .muted { color: #64748b; }
        .small { font-size: 8px; }
        .header { border-bottom: 3px solid #0d9488; padding-bottom: 10px; margin-bottom: 12px; }
        .header table { width: 100%; border-collapse: collapse; }
        .header td { vertical-align: top; }
        .brand { display: inline-block; background: #0d9488; color: #ffffff; padding: 6px 9px; border-radius: 5px; font-weight: bold; font-size: 12px; }
        .code { text-align: right; font-size: 11px; font-weight: bold; color: #0d9488; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .summary td { border: 1px solid #ccfbf1; padding: 6px 8px; background: #f0fdfa; }
        .summary .title { display: block; font-size: 7.5px; text-transform: uppercase; color: #0f766e; margin-bottom: 2px; }
        .summary .amount { font-size: 11px; font-weight: bold; color: #115e59; }
        .filtros { margin-bottom: 10px; border: 1px solid #e2e8f0; border-radius: 5px; padding: 6px 8px; font-size: 8px; color: #475569; }
        table.items { width: 100%; border-collapse: collapse; }
        table.items thead th { background: #0f172a; color: #ffffff; font-size: 7.5px; text-transform: uppercase; padding: 5px 4px; text-align: left; }
        table.items tbody td { border-bottom: 1px solid #e2e8f0; padding: 4px; font-size: 8px; vertical-align: top; }
        table.items tbody tr:nth-child(even) td { background: #f8fafc; }
        .right { text-align: right; }
        .center { text-align: center; }
        table.items tfoot td { border-top: 2px solid #cbd5e1; padding: 5px 4px; font-weight: bold; font-size: 8.5px; background: #f1f5f9; }
        .footer { margin-top: 12px; border-top: 1px solid #e2e8f0; padding-top: 8px; color: #94a3b8; font-size: 7.5px; }
    </style>
</head>
<body>
    <div class="header">
        <table>
            <tr>
                <td>
                    <span class="brand">CP</span>
                    <h1 style="margin-top: 6px;">Próximos pagos de cuentas por pagar</h1>
                    <p class="muted">{{ config('app.name') }}</p>
                </td>
                <td class="code">
                    {{ $totales['cantidad'] }} recordatorio(s) al {{ now()->format('d/m/Y') }}<br>
                    <span class="muted" style="font-weight: normal;">Generado por {{ auth()->user()?->name ?? 'Sistema' }} el {{ now()->format('d/m/Y H:i') }}</span>
                </td>
            </tr>
        </table>
    </div>

    <table class="summary">
        <tr>
            <td>
                <span class="title">Próximos recordatorios</span>
                <span class="amount">{{ $totales['cantidad'] }}</span>
            </td>
            <td>
                <span class="title">Total de la deuda</span>
                <span class="amount">${{ number_format($totales['deuda'], 2) }}</span>
            </td>
            <td>
                <span class="title">Pagado</span>
                <span class="amount">${{ number_format($totales['pagado'], 2) }}</span>
            </td>
            <td>
                <span class="title">Saldo por pagar</span>
                <span class="amount">${{ number_format($totales['saldo'], 2) }}</span>
            </td>
            <td>
                <span class="title">En los próximos 30 días</span>
                <span class="amount">{{ $totales['proximos30'] }}</span>
            </td>
        </tr>
    </table>

    @if (filled($filtros['q'] ?? null) || filled($filtros['proveedor'] ?? null) || filled($filtros['desde'] ?? null) || filled($filtros['hasta'] ?? null))
        <div class="filtros">
            <strong>Filtros:</strong>
            @if (filled($filtros['q'] ?? null)) Búsqueda «{{ $filtros['q'] }}». @endif
            @if (filled($filtros['proveedor'] ?? null)) Proveedor ID {{ $filtros['proveedor'] }}. @endif
            @if (filled($filtros['desde'] ?? null)) Desde {{ $filtros['desde'] }}. @endif
            @if (filled($filtros['hasta'] ?? null)) Hasta {{ $filtros['hasta'] }}. @endif
        </div>
    @endif

    <table class="items">
        <thead>
            <tr>
                <th style="width: 11%;">Código</th>
                <th style="width: 17%;">Proveedor</th>
                <th style="width: 22%;">Concepto</th>
                <th style="width: 11%;">Próxima fecha</th>
                <th style="width: 7%;" class="center">Días</th>
                <th style="width: 10%;" class="right">Deuda</th>
                <th style="width: 9%;" class="right">Pagado</th>
                <th style="width: 9%;" class="right">Saldo</th>
                <th style="width: 4%;" class="center">Abonos</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($obligaciones as $payable)
                <tr>
                    <td>{{ $payable->codigo }}</td>
                    <td>{{ $payable->supplier->nombre }}</td>
                    <td>{{ $payable->concepto }}</td>
                    <td>{{ $payable->fecha_proxima_pago->format('d/m/Y') }}</td>
                    <td class="center">{{ (int) round($payable->fecha_proxima_pago->diffInDays(today(), true)) }}</td>
                    <td class="right">${{ number_format((float) $payable->monto, 2) }}</td>
                    <td class="right">${{ number_format($payable->total_pagado, 2) }}</td>
                    <td class="right">${{ number_format($payable->saldo_pendiente, 2) }}</td>
                    <td class="center">{{ $payable->abonos_registrados }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="center muted" style="padding: 16px;">No hay próximos pagos con los filtros seleccionados.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="5">Totales ({{ $totales['cantidad'] }} recordatorio(s))</td>
                <td class="right">${{ number_format($totales['deuda'], 2) }}</td>
                <td class="right">${{ number_format($totales['pagado'], 2) }}</td>
                <td class="right">${{ number_format($totales['saldo'], 2) }}</td>
                <td></td>
            </tr>
        </tfoot>
    </table>

    <div class="footer">
        <p>{{ config('app.name') }} · Reporte generado el {{ now()->format('d/m/Y H:i') }} · Montos en USD.</p>
        <p>La próxima fecha es un recordatorio mensual o trimestral calculado desde la primera fecha de pago: se mueve uno o tres meses por cada abono normal y se anula al saldar o cancelar. La prima no mueve la fecha. Las obligaciones con anticipo y BL usan un vencimiento único. No genera mora ni intereses.</p>
    </div>
</body>
</html>
