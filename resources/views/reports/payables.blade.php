@extends('layouts.app')

@section('title', 'Consolidado de cuentas por pagar')
@section('heading', 'Consolidado de cuentas por pagar')
@section('subheading', 'Obligaciones por pagar con sus montos y saldos al '.\Illuminate\Support\Carbon::today()->format('d/m/Y').'.')

@section('content')
    @php
        $hayFiltros = collect($filtros)->contains(fn ($valor) => filled($valor));
    @endphp

    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <a href="{{ route('reports.index') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-slate-500 transition hover:text-indigo-600">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18"/></svg>
            Volver a reportes
        </a>
        <a href="{{ route('reports.payables.pdf', $filtros) }}" class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>
            Descargar PDF
        </a>
    </div>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Obligaciones" :value="$totales['cantidad']" hint="Incluidas en el filtro actual" tone="slate" />
        <x-stat-card label="Total de la deuda" :value="'$'.number_format($totales['monto'], 2)" hint="Monto original de las obligaciones" tone="indigo" />
        <x-stat-card label="Pagado" :value="'$'.number_format($totales['pagado'], 2)" hint="Pagos y primas registrados" tone="emerald" />
        <x-stat-card label="Saldo por pagar" :value="'$'.number_format($totales['saldo'], 2)" hint="Monto menos pagos" tone="rose" />
    </div>

    <form method="GET" action="{{ route('reports.payables') }}" class="mb-6 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
            <div class="xl:col-span-2">
                <label for="q" class="sr-only">Buscar</label>
                <input id="q" name="q" type="search" value="{{ $filtros['q'] ?? '' }}" placeholder="Buscar por código, proveedor o concepto…" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
            </div>
            <div>
                <label for="estado" class="sr-only">Estado</label>
                <select id="estado" name="estado" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                    <option value="">Todos los estados</option>
                    @foreach ($estados as $valor => $etiqueta)
                        <option value="{{ $valor }}" @selected(($filtros['estado'] ?? '') === (string) $valor)>{{ $etiqueta }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="proveedor" class="sr-only">Proveedor</label>
                <select id="proveedor" name="proveedor" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                    <option value="">Todos los proveedores</option>
                    @foreach ($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" @selected((string) ($filtros['proveedor'] ?? '') === (string) $supplier->id)>{{ $supplier->nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="tipo_pago" class="sr-only">Tipo de pago</label>
                <select id="tipo_pago" name="tipo_pago" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                    <option value="">Todos los tipos de pago</option>
                    @foreach ($tiposPago as $valor => $etiqueta)
                        <option value="{{ $valor }}" @selected(($filtros['tipo_pago'] ?? '') === (string) $valor)>{{ $etiqueta }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="frecuencia_recordatorio" class="sr-only">Frecuencia del recordatorio</label>
                <select id="frecuencia_recordatorio" name="frecuencia_recordatorio" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                    <option value="">Todas las frecuencias</option>
                    @foreach ($frecuencias as $valor => $etiqueta)
                        <option value="{{ $valor }}" @selected(($filtros['frecuencia_recordatorio'] ?? '') === (string) $valor)>{{ $etiqueta }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="desde" class="sr-only">Desde</label>
                <input id="desde" name="desde" type="date" value="{{ $filtros['desde'] ?? '' }}" title="Emisión desde" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
            </div>
            <div>
                <label for="hasta" class="sr-only">Hasta</label>
                <input id="hasta" name="hasta" type="date" value="{{ $filtros['hasta'] ?? '' }}" title="Emisión hasta" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
            </div>
        </div>
        <div class="mt-4 flex gap-3">
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-slate-700">Filtrar</button>
            @if ($hayFiltros)
                <a href="{{ route('reports.payables') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50">Limpiar</a>
            @endif
        </div>
    </form>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-col gap-2 border-b border-slate-200 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-lg font-semibold text-slate-900">Obligaciones</h2>
                <p class="text-xs text-slate-500">{{ $totales['cantidad'] }} obligación(es) · Monto ${{ number_format($totales['monto'], 2) }} · Pagado ${{ number_format($totales['pagado'], 2) }}</p>
            </div>
            <p class="text-sm font-semibold text-rose-600">Saldo: ${{ number_format($totales['saldo'], 2) }}</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Código</th>
                        <th class="px-5 py-3">Proveedor</th>
                        <th class="px-5 py-3">Concepto</th>
                        <th class="px-5 py-3">Tipo de pago</th>
                        <th class="px-5 py-3">Próximo pago</th>
                        <th class="px-5 py-3">Emisión</th>
                        <th class="px-5 py-3 text-right">Total</th>
                        <th class="px-5 py-3 text-right">Pagado</th>
                        <th class="px-5 py-3 text-right">Saldo</th>
                        <th class="px-5 py-3">Estado</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($payables as $payable)
                        <tr>
                            <td class="px-5 py-3 font-medium text-indigo-600">{{ $payable->codigo }}</td>
                            <td class="px-5 py-3 text-slate-800">{{ $payable->supplier->nombre }}</td>
                            <td class="px-5 py-3 text-slate-500">{{ $payable->concepto }}</td>
                            <td class="px-5 py-3 text-slate-500">{{ $payable->tipo_pago?->label() ?? 'Crédito normal' }}</td>
                            <td class="whitespace-nowrap px-5 py-3 text-slate-500">{{ $payable->estaEnEsperaDeBl() ? 'En espera de BL' : ($payable->fecha_proxima_pago?->format('d/m/Y') ?? '—') }}</td>
                            <td class="whitespace-nowrap px-5 py-3 text-slate-500">{{ $payable->fecha_emision?->format('d/m/Y') ?? '—' }}</td>
                            <td class="px-5 py-3 text-right text-slate-700"><x-money :value="$payable->monto" /></td>
                            <td class="px-5 py-3 text-right text-slate-500"><x-money :value="$payable->total_pagado" /></td>
                            <td class="px-5 py-3 text-right font-medium text-rose-600"><x-money :value="$payable->saldo_pendiente" /></td>
                            <td class="px-5 py-3"><x-status-badge :status="$payable->estado" /></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="px-5 py-6 text-center text-slate-500">No hay obligaciones que coincidan con los filtros.</td>
                        </tr>
                    @endforelse
                </tbody>
                @if ($payables->isNotEmpty())
                    <tfoot class="bg-slate-50 text-sm font-semibold text-slate-700">
                        <tr>
                            <td colspan="6" class="px-5 py-3">Totales ({{ $totales['cantidad'] }} obligación(es))</td>
                            <td class="px-5 py-3 text-right"><x-money :value="$totales['monto']" /></td>
                            <td class="px-5 py-3 text-right"><x-money :value="$totales['pagado']" /></td>
                            <td class="px-5 py-3 text-right text-rose-600"><x-money :value="$totales['saldo']" /></td>
                            <td></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </section>
@endsection
