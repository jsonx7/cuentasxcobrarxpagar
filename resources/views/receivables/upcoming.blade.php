@extends('layouts.app')

@section('title', 'Próximos vencimientos y pendientes')
@section('heading', 'Próximos vencimientos y pendientes')
@section('subheading', 'Cuotas pendientes con vencimiento desde el '.\Illuminate\Support\Carbon::today()->format('d/m/Y').'.')

@section('content')
    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <a href="{{ route('receivables.index') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-slate-500 transition hover:text-indigo-600">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18"/></svg>
            Volver a cuentas por cobrar
        </a>

        <div class="flex flex-wrap gap-2">
            <a href="{{ route('reports.overdue') }}" class="inline-flex items-center gap-2 rounded-lg border border-rose-200 bg-white px-3.5 py-2 text-sm font-medium text-rose-700 transition hover:bg-rose-50">
                Ver vencidas
            </a>
            <a href="{{ route('receivables.upcoming.pdf', array_filter($filtros, fn ($valor) => filled($valor))) }}" class="inline-flex items-center gap-2 rounded-lg border border-teal-300 bg-teal-50 px-3.5 py-2 text-sm font-medium text-teal-700 transition hover:bg-teal-100">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/></svg>
                Descargar PDF
            </a>
        </div>
    </div>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Cuotas pendientes" :value="$totales['cantidad']" hint="Con vencimiento desde hoy" tone="indigo" />
        <x-stat-card label="Contratos" :value="$totales['contratos']" hint="Cuentas por cobrar activas" tone="slate" />
        <x-stat-card label="Saldo pendiente" :value="'$'.number_format($totales['saldo'], 2)" hint="Capital e intereses por cobrar" tone="amber" />
        <x-stat-card label="Próximos 30 días" :value="$totales['proximos30']" :hint="'Hasta el '.\Illuminate\Support\Carbon::today()->addDays(30)->format('d/m/Y')" tone="sky" />
    </div>

    <form method="GET" action="{{ route('receivables.upcoming') }}" class="mb-6 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
            <div>
                <label for="q" class="block text-xs font-medium text-slate-500">Buscar</label>
                <input id="q" name="q" type="search" value="{{ $filtros['q'] ?? '' }}" placeholder="Código o cliente…" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
            </div>
            <div>
                <label for="client" class="block text-xs font-medium text-slate-500">Cliente</label>
                <select id="client" name="client" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                    <option value="">Todos los clientes</option>
                    @foreach ($clients as $client)
                        <option value="{{ $client->id }}" @selected((string) ($filtros['client'] ?? '') === (string) $client->id)>{{ $client->nombre }}</option>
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
            <a href="{{ route('receivables.upcoming') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50">Limpiar</a>
        </div>
    </form>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Contrato</th>
                        <th class="px-5 py-3">Cliente</th>
                        <th class="px-5 py-3 text-center">Cuota / Venc.</th>
                        <th class="px-5 py-3">Vencimiento</th>
                        <th class="px-5 py-3 text-center">Días</th>
                        <th class="px-5 py-3 text-right">Monto</th>
                        <th class="px-5 py-3 text-right">Pagado</th>
                        <th class="px-5 py-3 text-right">Saldo</th>
                        <th class="px-5 py-3">Estado</th>
                        <th class="px-5 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($cuotas as $cuota)
                        <tr class="transition hover:bg-indigo-50/40">
                            <td class="px-5 py-3">
                                <a href="{{ route('receivables.show', $cuota->receivable) }}" class="font-semibold text-indigo-600 hover:text-indigo-700">{{ $cuota->receivable->codigo }}</a>
                            </td>
                            <td class="px-5 py-3">
                                <p class="font-medium text-slate-800">{{ $cuota->receivable->client->nombre }}</p>
                                <p class="text-xs text-slate-400">{{ $cuota->receivable->isIrregular() ? 'Pagos irregulares' : $cuota->receivable->frecuencia->label() }}</p>
                            </td>
                            <td class="px-5 py-3 text-center text-slate-600">{{ $cuota->receivable->isIrregular() ? 'Vencimiento' : $cuota->numero }}</td>
                            <td class="whitespace-nowrap px-5 py-3 font-medium text-indigo-600">{{ $cuota->fecha_vencimiento?->format('d/m/Y') }}</td>
                            <td class="px-5 py-3 text-center text-slate-600">
                                {{ $cuota->dias_para_vencer === 0 ? 'Hoy' : $cuota->dias_para_vencer.' d' }}
                            </td>
                            <td class="px-5 py-3 text-right text-slate-700"><x-money :value="$cuota->monto" /></td>
                            <td class="px-5 py-3 text-right text-slate-500"><x-money :value="$cuota->monto_pagado" /></td>
                            <td class="px-5 py-3 text-right font-medium text-amber-600"><x-money :value="$cuota->saldo" /></td>
                            <td class="px-5 py-3"><x-status-badge :status="$cuota->estado" /></td>
                            <td class="px-5 py-3 text-right">
                                <a href="{{ route('receivables.show', $cuota->receivable) }}" class="text-xs font-medium text-indigo-600 hover:text-indigo-700">Ver</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="px-5 py-8 text-center text-sm text-slate-500">No hay próximos vencimientos con los filtros seleccionados.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($cuotas->hasPages())
            <div class="border-t border-slate-100 px-5 py-4">
                {{ $cuotas->links() }}
            </div>
        @endif
    </section>
@endsection
