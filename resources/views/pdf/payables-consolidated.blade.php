<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Consolidado de cuentas por pagar</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #1e293b; margin: 0; }
        h1 { font-size: 18px; margin: 0; color: #0f172a; }
        p { margin: 0; }
        .muted { color: #64748b; }
        .header { border-bottom: 3px solid #0f766e; padding-bottom: 10px; margin-bottom: 12px; }
        .header table { width: 100%; border-collapse: collapse; }
        .header td { vertical-align: top; }
        .brand { display: inline-block; background: #0f766e; color: #fff; padding: 6px 9px; border-radius: 5px; font-weight: bold; font-size: 12px; }
        .code { text-align: right; font-size: 11px; font-weight: bold; color: #0f766e; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .summary td { border: 1px solid #e2e8f0; padding: 6px 9px; background: #f8fafc; }
        .summary .title { display: block; font-size: 7.5px; text-transform: uppercase; color: #64748b; margin-bottom: 2px; }
        .summary .amount { font-size: 11px; font-weight: bold; color: #0f172a; }
        table.items { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        table.items thead th { background: #0f172a; color: #fff; font-size: 7.5px; text-transform: uppercase; padding: 5px 4px; text-align: left; }
        table.items tbody td { border-bottom: 1px solid #e2e8f0; padding: 4px 4px; vertical-align: top; }
        table.items tbody tr:nth-child(even) td { background: #f8fafc; }
        table.items tfoot td { border-top: 2px solid #cbd5e1; padding: 5px 4px; font-weight: bold; background: #f1f5f9; font-size: 8.5px; }
        .right { text-align: right; }
        .center { text-align: center; }
        .badge { display: inline-block; padding: 2px 5px; border-radius: 7px; font-size: 7px; font-weight: bold; }
        .badge-pendiente { background: #e0f2fe; color: #0369a1; }
        .badge-parcial { background: #fef3c7; color: #b45309; }
        .badge-pagado { background: #d1fae5; color: #047857; }
        .badge-cancelado { background: #e2e8f0; color: #475569; }
        .footer { margin-top: 12px; border-top: 1px solid #e2e8f0; padding-top: 8px; color: #94a3b8; font-size: 7.5px; }
    </style>
</head>
<body>
    <div class="header">
        <table>
            <tr>
                <td>
                    <span class="brand">CYP</span>
                    <h1 style="margin-top: 6px;">Consolidado de cuentas por pagar</h1>
                    <p class="muted">{{ config('app.name') }}</p>
                </td>
                <td class="code">
                    {{ $totales['cantidad'] }} obligación(es)<br>
                    <span class="muted" style="font-weight: normal;">Generado el {{ now()->format('d/m/Y H:i') }}</span>
                </td>
            </tr>
        </table>
    </div>

    <table class="summary">
        <tr>
            <td>
                <span class="title">Total de la deuda</span>
                <span class="amount">${{ number_format($totales['monto'], 2) }}</span>
            </td>
            <td>
                <span class="title">Pagado</span>
                <span class="amount">${{ number_format($totales['pagado'], 2) }}</span>
            </td>
            <td>
                <span class="title">Saldo por pagar</span>
                <span class="amount">${{ number_format($totales['saldo'], 2) }}</span>
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th style="width: 8%;">Código</th>
                <th style="width: 16%;">Proveedor</th>
                <th style="width: 18%;">Concepto</th>
                <th style="width: 11%;">Tipo de pago</th>
                <th style="width: 11%;">Próximo pago</th>
                <th style="width: 9%;">Emisión</th>
                <th style="width: 9%;" class="right">Total</th>
                <th style="width: 8%;" class="right">Pagado</th>
                <th style="width: 8%;" class="right">Saldo</th>
                <th style="width: 9%;">Estado</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($payables as $payable)
                <tr>
                    <td>{{ $payable->codigo }}</td>
                    <td>{{ $payable->supplier->nombre }}</td>
                    <td>{{ $payable->concepto }}</td>
                    <td>{{ $payable->tipo_pago?->label() ?? 'Crédito normal' }}</td>
                    <td>{{ $payable->estaEnEsperaDeBl() ? 'En espera de BL' : ($payable->fecha_proxima_pago?->format('d/m/Y') ?? '—') }}</td>
                    <td>{{ $payable->fecha_emision?->format('d/m/Y') ?? '—' }}</td>
                    <td class="right">${{ number_format((float) $payable->monto, 2) }}</td>
                    <td class="right">${{ number_format($payable->total_pagado, 2) }}</td>
                    <td class="right">${{ number_format($payable->saldo_pendiente, 2) }}</td>
                    <td><span class="badge badge-{{ $payable->estado->value }}">{{ $payable->estado->label() }}</span></td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" class="center muted" style="padding: 14px;">No hay obligaciones para los filtros seleccionados.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="6">Totales ({{ $totales['cantidad'] }} obligación(es))</td>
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
