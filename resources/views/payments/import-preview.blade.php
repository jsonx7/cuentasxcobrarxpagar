@extends('layouts.app')

@section('title', 'Vista previa de importación de abonos')
@section('heading', 'Vista previa de importación de abonos')
@section('subheading', 'Revisa los abonos detectados antes de confirmar. Solo se registrarán las filas válidas.')

@section('content')
    @php
        $totales = $plan['totales'] ?? [];
        $money = fn ($value) => '$'.number_format((float) $value, 2);
        $rows = $plan['rows'] ?? [];
    @endphp

    <div class="mb-5 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <a href="{{ route('payments.import.create') }}" class="inline-flex items-center gap-2 text-sm font-medium text-slate-500 transition hover:text-slate-700">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18"/></svg>
            Volver a importar abonos
        </a>
        <div class="text-xs text-slate-500">
            Archivo: <span class="font-medium text-slate-700">{{ $plan['archivo'] }}</span>
            · Hoja: <span class="font-medium text-slate-700">{{ $plan['hoja'] }}</span>
        </div>
    </div>

    @if (! empty($plan['errors']))
        <div class="mb-5 rounded-xl border border-rose-200 bg-rose-50 p-4">
            <p class="text-sm font-semibold text-rose-800">No se puede importar este archivo.</p>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-rose-700">
                @foreach ($plan['errors'] as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (! empty($plan['warnings']))
        <div class="mb-5 rounded-xl border border-amber-200 bg-amber-50 p-4">
            <p class="text-sm font-semibold text-amber-900">Avisos de la importación</p>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-amber-800">
                @foreach ($plan['warnings'] as $warning)
                    <li>{{ $warning }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Filas con abono" :value="(string) ($totales['filas'] ?? 0)" hint="Detectadas en el archivo" tone="slate" />
        <x-stat-card label="Válidas" :value="(string) ($totales['validas'] ?? 0)" hint="Listas para importar" tone="emerald" />
        <x-stat-card label="Con error" :value="(string) ($totales['invalidas'] ?? 0)" hint="Se reportarán al confirmar" tone="rose" />
        <x-stat-card label="Total a abonar" :value="$money($totales['monto'] ?? 0)" hint="Suma de filas válidas" tone="indigo" />
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="xl:col-span-2">
            <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-800">Detalle de filas</h2>
                        <p class="mt-1 text-xs text-slate-500">Las filas con error no se registrarán; las válidas sí, aunque haya otras con error.</p>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th class="px-4 py-3 text-left font-semibold text-slate-600">Fila</th>
                                <th class="px-4 py-3 text-left font-semibold text-slate-600">Contrato / Cliente</th>
                                <th class="px-4 py-3 text-left font-semibold text-slate-600">Cuota</th>
                                <th class="px-4 py-3 text-left font-semibold text-slate-600">Fecha pago</th>
                                <th class="px-4 py-3 text-right font-semibold text-slate-600">Monto</th>
                                <th class="px-4 py-3 text-left font-semibold text-slate-600">Método</th>
                                <th class="px-4 py-3 text-left font-semibold text-slate-600">Resultado</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @forelse ($rows as $row)
                                <tr class="{{ $row['valida'] ? '' : 'bg-rose-50/40' }}">
                                    <td class="px-4 py-3 text-slate-600">{{ $row['fila'] }}</td>
                                    <td class="px-4 py-3">
                                        <p class="font-medium text-slate-800">{{ $row['contrato_codigo'] ?? '—' }}</p>
                                        <p class="text-xs text-slate-500">{{ $row['cliente'] ?? 'Cuota no encontrada' }}</p>
                                    </td>
                                    <td class="px-4 py-3 text-slate-600">
                                        <p>#{{ $row['cuota_numero'] ?? '—' }} · vence {{ $row['fecha_vencimiento'] ?? '—' }}</p>
                                        <p class="text-xs text-slate-500">Saldo cuota: {{ $row['saldo_cuota'] !== null ? $money($row['saldo_cuota']) : '—' }}</p>
                                    </td>
                                    <td class="px-4 py-3 text-slate-600">{{ $row['fecha_pago_display'] ?? $row['fecha_pago'] ?? '—' }}</td>
                                    <td class="px-4 py-3 text-right font-medium text-slate-800">{{ $row['monto'] !== null ? $money($row['monto']) : '—' }}</td>
                                    <td class="px-4 py-3 text-slate-600">{{ $row['metodo_label'] ?? $row['metodo'] ?? '—' }}</td>
                                    <td class="px-4 py-3">
                                        @if ($row['valida'])
                                            <span class="inline-flex rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-700">Válida</span>
                                        @else
                                            <span class="inline-flex rounded-full bg-rose-100 px-2.5 py-1 text-xs font-semibold text-rose-700">Con error</span>
                                            <ul class="mt-2 list-disc space-y-1 pl-4 text-xs text-rose-700">
                                                @foreach ($row['errors'] as $error)
                                                    <li>{{ $error }}</li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="px-4 py-10 text-center text-sm text-slate-500">No se detectaron filas con abono.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <div class="space-y-6">
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-sm font-semibold text-slate-800">Confirmar importación</h2>
                <p class="mt-2 text-sm text-slate-600">Se registrarán {{ $totales['validas'] ?? 0 }} abono(s) por un total de <span class="font-semibold text-slate-900">{{ $money($totales['monto'] ?? 0) }}</span>.</p>
                <p class="mt-2 text-xs text-slate-500">Las filas con error no se registrarán y se mostrarán al final.</p>

                @if (($plan['puede_importar'] ?? false) === true)
                    <form method="POST" action="{{ route('payments.import.store') }}" class="mt-4">
                        @csrf
                        <input type="hidden" name="token" value="{{ $plan['token'] }}">
                        <button type="submit" class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-500">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>
                            Confirmar e importar abonos válidos
                        </button>
                    </form>
                @else
                    <div class="mt-4 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-medium text-rose-700">
                        Corrige el archivo para poder importar.
                    </div>
                @endif

                <a href="{{ route('payments.import.create') }}" class="mt-3 inline-flex w-full items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 transition hover:bg-slate-50">
                    Subir otro archivo
                </a>
            </section>
        </div>
    </div>
@endsection
