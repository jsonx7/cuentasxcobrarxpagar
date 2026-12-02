<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Próximos vencimientos y pendientes</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #1e293b; margin: 0; }
        h1 { font-size: 18px; margin: 0; color: #0f172a; }
        p { margin: 0; }
        .muted { color: #64748b; }
        .header { border-bottom: 3px solid #0d9488; padding-bottom: 10px; margin-bottom: 12px; }
        .header table { width: 100%; border-collapse: collapse; }
        .header td { vertical-align: top; }
        .brand { display: inline-block; background: #0d9488; color: #fff; padding: 6px 9px; border-radius: 5px; font-weight: bold; font-size: 12px; }
        .code { text-align: right; font-size: 11px; font-weight: bold; color: #0f766e; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .summary td { border: 1px solid #99f6e4; padding: 6px 9px; background: #f0fdfa; }
        .summary .title { display: block; font-size: 7.5px; text-transform: uppercase; color: #115e59; margin-bottom: 2px; }
        .summary .amount { font-size: 11px; font-weight: bold; color: #134e4a; }
        table.items { width: 100%; border-collapse: collapse; }
        table.items thead th { background: #0f172a; color: #fff; font-size: 7.5px; text-transform: uppercase; padding: 5px 4px; text-align: left; }
        table.items tbody td { border-bottom: 1px solid #e2e8f0; padding: 4px 4px; vertical-align: top; }
        table.items tbody tr:nth-child(even) td { background: #f7fdfc; }
        table.items tfoot td { border-top: 2px solid #cbd5e1; padding: 5px 4px; font-weight: bold; background: #f1f5f9; font-size: 8.5px; }
        .right { text-align: right; }
        .center { text-align: center; }
        .soon { color: #b45309; font-weight: bold; }
        .footer { margin-top: 12px; border-top: 1px solid #e2e8f0; padding-top: 8px; color: #94a3b8; font-size: 7.5px; }
        .filtros { margin-top: 4px; color: #64748b; font-size: 7.5px; }
    </style>
</head>
<body>
    <div class="header">
        <table>
            <tr>
                <td>
                    <span class="brand">CR</span>
                    <h1 style="margin-top: 6px;">Próximos vencimientos y pendientes</h1>
                    <p class="muted">{{ config('app.name') }} · Cuotas pendientes con vencimiento desde el {{ now()->format('d/m/Y') }}</p>
                </td>
                <td class="code">
                    {{ $totales['cantidad'] }} cuota(s)<br>
                    <span class="muted" style="font-weight: normal;">Generado el {{ now()->format('d/m/Y H:i') }}</span>
                </td>
            </tr>
        </table>

        @php
            $partesFiltros = array_filter([
                filled($filtros['q'] ?? null) ? 'Búsqueda: '.$filtros['q'] : null,
                filled($filtros['client'] ?? null) ? 'Cliente ID: '.$filtros['client'] : null,
                filled($filtros['desde'] ?? null) ? 'Desde: '.\Illuminate\Support\Carbon::parse($filtros['desde'])->format('d/m/Y') : null,
                filled($filtros['hasta'] ?? null) ? 'Hasta: '.\Illuminate\Support\Carbon::parse($filtros['hasta'])->format('d/m/Y') : null,
            ]);
        @endphp
        @if ($partesFiltros)
            <p class="filtros">Filtros — {{ implode(' · ', $partesFiltros) }}</p>
        @endif
    </div>

    <table class="summary">
        <tr>
            <td>
                <span class="title">Cuotas pendientes</span>
                <span class="amount">{{ $totales['cantidad'] }}</span>
            </td>
            <td>
                <span class="title">Contratos</span>
                <span class="amount">{{ $totales['contratos'] }}</span>
            </td>
            <td>
                <span class="title">Saldo pendiente</span>
                <span class="amount">${{ number_format($totales['saldo'], 2) }}</span>
            </td>
            <td>
                <span class="title">Próximos 30 días</span>
                <span class="amount">{{ $totales['proximos30'] }}</span>
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th style="width: 11%;">Contrato</th>
                <th style="width: 22%;">Cliente</th>
                <th style="width: 8%;" class="center">Cuota / Venc.</th>
                <th style="width: 11%;">Vence</th>
                <th style="width: 7%;" class="center">Días</th>
                <th style="width: 10%;" class="right">Monto</th>
                <th style="width: 10%;" class="right">Pagado</th>
                <th style="width: 10%;" class="right">Saldo</th>
                <th style="width: 11%;">Estado</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($cuotas as $cuota)
                <tr>
                    <td>{{ $cuota->receivable->codigo }}</td>
                    <td>{{ $cuota->receivable->client->nombre }}</td>
                    <td class="center">{{ $cuota->receivable->isIrregular() ? 'Vencimiento' : $cuota->numero }}</td>
                    <td>{{ $cuota->fecha_vencimiento?->format('d/m/Y') }}</td>
                    <td class="center {{ $cuota->dias_para_vencer <= 7 ? 'soon' : '' }}">
                        {{ $cuota->dias_para_vencer === 0 ? 'Hoy' : $cuota->dias_para_vencer.' d' }}
                    </td>
                    <td class="right">${{ number_format((float) $cuota->monto, 2) }}</td>
                    <td class="right">${{ number_format((float) $cuota->monto_pagado, 2) }}</td>
                    <td class="right">${{ number_format($cuota->saldo, 2) }}</td>
                    <td>{{ $cuota->estado->label() }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="center muted" style="padding: 16px;">No hay próximos vencimientos para los filtros seleccionados.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="5">Total ({{ $totales['cantidad'] }} cuota(s) · {{ $totales['contratos'] }} contrato(s))</td>
                <td class="right">${{ number_format($totales['monto'], 2) }}</td>
                <td class="right">${{ number_format($totales['pagado'], 2) }}</td>
                <td class="right">${{ number_format($totales['saldo'], 2) }}</td>
                <td></td>
            </tr>
        </tfoot>
    </table>

    <div class="footer">
        <p>{{ config('app.name') }} · Reporte generado por {{ auth()->user()?->name ?? 'Sistema' }} · Montos en USD.</p>
    </div>
</body>
</html>
