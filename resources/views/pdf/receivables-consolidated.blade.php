<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Consolidado de cuentas por cobrar</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #1e293b; margin: 0; }
        h1 { font-size: 18px; margin: 0; color: #0f172a; }
        p { margin: 0; }
        .muted { color: #64748b; }
        .header { border-bottom: 3px solid #4f46e5; padding-bottom: 10px; margin-bottom: 12px; }
        .header table { width: 100%; border-collapse: collapse; }
        .header td { vertical-align: top; }
        .brand { display: inline-block; background: #4f46e5; color: #fff; padding: 6px 9px; border-radius: 5px; font-weight: bold; font-size: 12px; }
        .code { text-align: right; font-size: 11px; font-weight: bold; color: #4f46e5; }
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
        .badge-activo { background: #e0f2fe; color: #0369a1; }
        .badge-pagado { background: #d1fae5; color: #047857; }
        .badge-parcial { background: #fef3c7; color: #b45309; }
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
                    <h1 style="margin-top: 6px;">Consolidado de cuentas por cobrar</h1>
                    <p class="muted">{{ config('app.name') }}</p>
                </td>
                <td class="code">
                    {{ $totales['cantidad'] }} contrato(s)<br>
                    <span class="muted" style="font-weight: normal;">Generado el {{ now()->format('d/m/Y H:i') }}</span>
                </td>
            </tr>
        </table>
    </div>

    <table class="summary">
        <tr>
            <td>
                <span class="title">Capital</span>
                <span class="amount">${{ number_format($totales['monto'], 2) }}</span>
            </td>
            <td>
                <span class="title">Total por cobrar</span>
                <span class="amount">${{ number_format($totales['total'], 2) }}</span>
            </td>
            <td>
                <span class="title">Pagado</span>
                <span class="amount">${{ number_format($totales['pagado'], 2) }}</span>
            </td>
            <td>
                <span class="title">Saldo pendiente</span>
                <span class="amount">${{ number_format($totales['saldo'], 2) }}</span>
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th style="width: 9%;">Código</th>
                <th style="width: 19%;">Cliente</th>
                <th style="width: 11%;">Modalidad</th>
                <th style="width: 10%;">Frecuencia</th>
                <th style="width: 9%;">Desembolso</th>
                <th style="width: 9%;" class="right">Capital</th>
                <th style="width: 10%;" class="right">Total</th>
                <th style="width: 9%;" class="right">Pagado</th>
                <th style="width: 9%;" class="right">Saldo</th>
                <th style="width: 10%;">Estado</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($receivables as $receivable)
                <tr>
                    <td>{{ $receivable->codigo }}</td>
                    <td>{{ $receivable->client->nombre }}</td>
                    <td>{{ $receivable->modalidad->label() }}</td>
                    <td>{{ $receivable->frecuencia->label() }}</td>
                    <td>{{ $receivable->fecha_desembolso?->format('d/m/Y') ?? '—' }}</td>
                    <td class="right">${{ number_format((float) $receivable->monto, 2) }}</td>
                    <td class="right">${{ number_format((float) $receivable->total_a_pagar, 2) }}</td>
                    <td class="right">${{ number_format($receivable->total_pagado, 2) }}</td>
                    <td class="right">${{ number_format($receivable->saldo_pendiente, 2) }}</td>
                    <td><span class="badge badge-{{ $receivable->estado->value }}">{{ $receivable->estado->label() }}</span></td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" class="center muted" style="padding: 14px;">No hay contratos para los filtros seleccionados.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="5">Totales ({{ $totales['cantidad'] }} contrato(s))</td>
                <td class="right">${{ number_format($totales['monto'], 2) }}</td>
                <td class="right">${{ number_format($totales['total'], 2) }}</td>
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
