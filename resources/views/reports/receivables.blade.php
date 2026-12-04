@extends('layouts.app')

@section('title', 'Consolidado de cuentas por cobrar')
@section('heading', 'Consolidado de cuentas por cobrar')
@section('subheading', 'Contratos por cobrar con sus montos y saldos al '.\Illuminate\Support\Carbon::today()->format('d/m/Y').'.')

@section('content')
    @php
        $hayFiltros = collect($filtros)->contains(fn ($valor) => filled($valor));
    @endphp

    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <a href="{{ route('reports.index') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-slate-500 transition hover:text-indigo-600">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18"/></svg>
            Volver a reportes
        </a>
        <a href="{{ route('reports.receivables.pdf', $filtros) }}" class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>
            Descargar PDF
        </a>
    </div>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Contratos" :value="$totales['cantidad']" hint="Incluidos en el filtro actual" tone="indigo" />
        <x-stat-card label="Total por cobrar" :value="'$'.number_format($totales['total'], 2)" hint="Capital + intereses" tone="sky" />
        <x-stat-card label="Pagado" :value="'$'.number_format($totales['pagado'], 2)" hint="Abonos registrados" tone="emerald" />
        <x-stat-card label="Saldo pendiente" :value="'$'.number_format($totales['saldo'], 2)" hint="Total menos pagos" tone="rose" />
    </div>

    <form method="GET" action="{{ route('reports.receivables') }}" class="mb-6 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-6">
            <div class="xl:col-span-2">
                <label for="q" class="sr-only">Buscar</label>
                <input id="q" name="q" type="search" value="{{ $filtros['q'] ?? '' }}" placeholder="Buscar por código, cliente, DUI o NIT…" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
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
                <label for="frecuencia" class="sr-only">Frecuencia</label>
                <select id="frecuencia" name="frecuencia" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                    <option value="">Todas las frecuencias</option>
                    @foreach ($frecuencias as $valor => $etiqueta)
                        <option value="{{ $valor }}" @selected(($filtros['frecuencia'] ?? '') === (string) $valor)>{{ $etiqueta }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="modalidad" class="sr-only">Modalidad</label>
                <select id="modalidad" name="modalidad" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                    <option value="">Todas las modalidades</option>
                    @foreach ($modalidades as $valor => $etiqueta)
                        <option value="{{ $valor }}" @selected(($filtros['modalidad'] ?? '') === (string) $valor)>{{ $etiqueta }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="desde" class="sr-only">Desde</label>
                <input id="desde" name="desde" type="date" value="{{ $filtros['desde'] ?? '' }}" title="Desembolso desde" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
            </div>
            <div>
                <label for="hasta" class="sr-only">Hasta</label>
                <input id="hasta" name="hasta" type="date" value="{{ $filtros['hasta'] ?? '' }}" title="Desembolso hasta" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
            </div>
        </div>
        <div class="mt-4 flex gap-3">
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-slate-700">Filtrar</button>
            @if ($hayFiltros)
                <a href="{{ route('reports.receivables') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50">Limpiar</a>
            @endif
        </div>
    </form>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-col gap-2 border-b border-slate-200 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-lg font-semibold text-slate-900">Contratos</h2>
                <p class="text-xs text-slate-500">{{ $totales['cantidad'] }} contrato(s) · Capital ${{ number_format($totales['monto'], 2) }} · Pagado ${{ number_format($totales['pagado'], 2) }}</p>
            </div>
            <p class="text-sm font-semibold text-emerald-600">Saldo: ${{ number_format($totales['saldo'], 2) }}</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Código</th>
                        <th class="px-5 py-3">Cliente</th>
                        <th class="px-5 py-3">Modalidad</th>
                        <th class="px-5 py-3">Frecuencia</th>
                        <th class="px-5 py-3">Desembolso</th>
                        <th class="px-5 py-3 text-right">Capital</th>
                        <th class="px-5 py-3 text-right">Total</th>
                        <th class="px-5 py-3 text-right">Pagado</th>
                        <th class="px-5 py-3 text-right">Saldo</th>
                        <th class="px-5 py-3">Estado</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($receivables as $receivable)
                        <tr>
                            <td class="px-5 py-3 font-medium text-indigo-600">{{ $receivable->codigo }}</td>
                            <td class="px-5 py-3 text-slate-800">{{ $receivable->client->nombre }}</td>
                            <td class="px-5 py-3 text-slate-500">{{ $receivable->modalidad->label() }}</td>
                            <td class="px-5 py-3 text-slate-500">{{ $receivable->frecuencia->label() }}</td>
                            <td class="whitespace-nowrap px-5 py-3 text-slate-500">{{ $receivable->fecha_desembolso?->format('d/m/Y') ?? '—' }}</td>
                            <td class="px-5 py-3 text-right text-slate-700"><x-money :value="$receivable->monto" /></td>
                            <td class="px-5 py-3 text-right text-slate-700"><x-money :value="$receivable->total_a_pagar" /></td>
                            <td class="px-5 py-3 text-right text-slate-500"><x-money :value="$receivable->total_pagado" /></td>
                            <td class="px-5 py-3 text-right font-medium text-emerald-600"><x-money :value="$receivable->saldo_pendiente" /></td>
                            <td class="px-5 py-3"><x-status-badge :status="$receivable->estado" /></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="px-5 py-6 text-center text-slate-500">No hay contratos que coincidan con los filtros.</td>
                        </tr>
                    @endforelse
                </tbody>
                @if ($receivables->isNotEmpty())
                    <tfoot class="bg-slate-50 text-sm font-semibold text-slate-700">
                        <tr>
                            <td colspan="5" class="px-5 py-3">Totales ({{ $totales['cantidad'] }} contrato(s))</td>
                            <td class="px-5 py-3 text-right"><x-money :value="$totales['monto']" /></td>
                            <td class="px-5 py-3 text-right"><x-money :value="$totales['total']" /></td>
                            <td class="px-5 py-3 text-right"><x-money :value="$totales['pagado']" /></td>
                            <td class="px-5 py-3 text-right text-emerald-600"><x-money :value="$totales['saldo']" /></td>
                            <td></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </section>
@endsection
