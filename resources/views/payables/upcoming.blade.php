@extends('layouts.app')

@section('title', 'Próximos pagos')
@section('heading', 'Próximos pagos')
@section('subheading', 'Recordatorios mensuales o trimestrales pendientes al '.\Illuminate\Support\Carbon::today()->format('d/m/Y').'. Solo recordatorio: sin mora ni intereses.')

@section('content')
    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <a href="{{ route('payables.index') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-slate-500 transition hover:text-indigo-600">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18"/></svg>
            Volver a cuentas por pagar
        </a>

        <div class="flex flex-wrap gap-2">
            <a href="{{ route('payables.overdue') }}" class="inline-flex items-center gap-2 rounded-lg border border-rose-200 bg-white px-3.5 py-2 text-sm font-medium text-rose-700 transition hover:bg-rose-50">
                Ver pagos vencidos
            </a>
            <a href="{{ route('payables.upcoming.pdf', array_filter($filtros, fn ($valor) => filled($valor))) }}" class="inline-flex items-center gap-2 rounded-lg border border-teal-300 bg-teal-50 px-3.5 py-2 text-sm font-medium text-teal-700 transition hover:bg-teal-100">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/></svg>
                Descargar PDF
            </a>
        </div>
    </div>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Próximos recordatorios" :value="$totales['cantidad']" hint="Con fecha desde hoy en adelante" tone="indigo" />
        <x-stat-card label="Total de la deuda" :value="'$'.number_format($totales['deuda'], 2)" hint="De las obligaciones listadas" tone="slate" />
        <x-stat-card label="Saldo por pagar" :value="'$'.number_format($totales['saldo'], 2)" hint="Total menos abonos y prima" tone="amber" />
        <x-stat-card label="En los próximos 30 días" :value="$totales['proximos30']" hint="Hasta el {{\Illuminate\Support\Carbon::today()->addDays(30)->format('d/m/Y')}}" tone="sky" />
    </div>

    <form method="GET" action="{{ route('payables.upcoming') }}" class="mb-6 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
            <div>
                <label for="q" class="block text-xs font-medium text-slate-500">Buscar</label>
                <input id="q" name="q" type="search" value="{{ $filtros['q'] ?? '' }}" placeholder="Código, concepto o proveedor…" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
            </div>
            <div>
                <label for="proveedor" class="block text-xs font-medium text-slate-500">Proveedor</label>
                <select id="proveedor" name="proveedor" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                    <option value="">Todos los proveedores</option>
                    @foreach ($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" @selected((string) ($filtros['proveedor'] ?? '') === (string) $supplier->id)>{{ $supplier->nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="desde" class="block text-xs font-medium text-slate-500">Desde</label>
                <input id="desde" name="desde" type="date" value="{{ $filtros['desde'] ?? '' }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
            </div>
            <div>
                <label for="hasta" class="block text-xs font-medium text-slate-500">Hasta</label>
                <input id="hasta" name="hasta" type="date" value="{{ $filtros['hasta'] ?? '' }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
            </div>
        </div>
        <div class="mt-3 flex flex-wrap gap-3">
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-slate-700">Filtrar</button>
            <a href="{{ route('payables.upcoming') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50">Limpiar</a>
        </div>
    </form>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Código</th>
                        <th class="px-5 py-3">Proveedor</th>
                        <th class="px-5 py-3">Concepto</th>
                        <th class="px-5 py-3">Próxima fecha</th>
                        <th class="px-5 py-3 text-center">Días</th>
                        <th class="px-5 py-3 text-right">Total de la deuda</th>
                        <th class="px-5 py-3 text-right">Pagado</th>
                        <th class="px-5 py-3 text-right">Saldo</th>
                        <th class="px-5 py-3">Estado</th>
                        <th class="px-5 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($payables as $payable)
                        <tr class="transition hover:bg-indigo-50/40">
                            <td class="px-5 py-3">
                                <a href="{{ route('payables.show', $payable) }}" class="font-semibold text-indigo-600 hover:text-indigo-700">{{ $payable->codigo }}</a>
                            </td>
                            <td class="px-5 py-3">
                                <p class="font-medium text-slate-800">{{ $payable->supplier->nombre }}</p>
                                <p class="text-xs text-slate-400">{{ $payable->supplier->documento ?: 'Sin '.$payable->supplier->tipo_documento }}</p>
                            </td>
                            <td class="px-5 py-3 text-slate-600">{{ $payable->concepto }}</td>
                            <td class="whitespace-nowrap px-5 py-3 font-medium text-indigo-600">{{ $payable->fecha_proxima_pago->format('d/m/Y') }}</td>
                            <td class="px-5 py-3 text-center text-slate-600">
                                {{ $payable->fecha_proxima_pago->isToday() ? 'Hoy' : (int) round($payable->fecha_proxima_pago->diffInDays(today(), true)).' d' }}
                            </td>
                            <td class="px-5 py-3 text-right font-medium text-slate-800"><x-money :value="$payable->monto" /></td>
                            <td class="px-5 py-3 text-right text-slate-500"><x-money :value="$payable->total_pagado" /></td>
                            <td class="px-5 py-3 text-right font-medium text-amber-600"><x-money :value="$payable->saldo_pendiente" /></td>
                            <td class="px-5 py-3"><x-status-badge :status="$payable->estado" /></td>
                            <td class="px-5 py-3 text-right">
                                <a href="{{ route('payables.show', $payable) }}" class="text-xs font-medium text-indigo-600 hover:text-indigo-700">Ver</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="px-5 py-8 text-center text-sm text-slate-500">No hay próximos pagos con los filtros seleccionados.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($payables->hasPages())
            <div class="border-t border-slate-100 px-5 py-4">
                {{ $payables->links() }}
            </div>
        @endif
    </section>
@endsection
