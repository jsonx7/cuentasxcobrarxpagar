@extends('layouts.app')

@section('title', 'Vista previa de importación')
@section('heading', 'Vista previa de importación')
@section('subheading', 'Revisa el cliente y las cuotas que se van a crear antes de confirmar.')

@section('content')
    @php
        $cliente = $plan['cliente'];
        $contrato = $plan['contrato'];
        $totales = $plan['totales'];
        $money = fn ($value) => '$'.number_format((float) $value, 2);
        $fecha = function ($value) {
            if (! $value) {
                return '—';
            }

            try {
                return \Illuminate\Support\Carbon::parse($value)->format('d/m/Y');
            } catch (\Throwable) {
                return '—';
            }
        };
        $documento = $plan['tipo'] === 'natural' ? ($cliente['dui'] ?? '—') : ($cliente['nit'] ?? '—');
    @endphp

    <div class="mb-5 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <a href="{{ route('receivables.import.create') }}" class="inline-flex items-center gap-2 text-sm font-medium text-slate-500 transition hover:text-slate-700">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18"/></svg>
            Subir otro archivo
        </a>
        <p class="text-xs text-slate-400">
            {{ $plan['archivo'] }} · hoja «{{ $plan['hoja'] }}»
            @if ($plan['hojas'] > 1)
                · {{ $plan['hojas'] }} hojas (solo la primera)
            @endif
        </p>
    </div>

    @if ($plan['errors'] !== [])
        <section class="mb-6 rounded-2xl border border-rose-200 bg-rose-50 p-5">
            <div class="flex items-start gap-3">
                <svg class="mt-0.5 h-5 w-5 shrink-0 text-rose-500" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m0 3h.008v.008H12v-.008zM21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <div>
                    <h2 class="text-sm font-semibold text-rose-900">Errores que impiden importar</h2>
                    <ul class="mt-2 list-inside list-disc space-y-1 text-sm text-rose-800">
                        @foreach ($plan['errors'] as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                    <p class="mt-2 text-xs text-rose-700">Corrige el Excel y vuelve a subirlo. No se ha creado nada.</p>
                </div>
            </div>
        </section>
    @endif

    @if ($plan['duplicado'])
        <section class="mb-6 rounded-2xl border border-rose-200 bg-rose-50 p-5">
            <h2 class="text-sm font-semibold text-rose-900">Contrato duplicado</h2>
            <p class="mt-1 text-sm text-rose-800">
                Ya existe el contrato <strong>{{ $plan['duplicado'] }}</strong> para este cliente con el mismo monto, tasa, plazo y primera fecha.
                No se importará para evitar duplicados.
            </p>
        </section>
    @endif

    @if ($plan['warnings'] !== [])
        <section class="mb-6 rounded-2xl border border-amber-200 bg-amber-50 p-5">
            <div class="flex items-start gap-3">
                <svg class="mt-0.5 h-5 w-5 shrink-0 text-amber-500" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/></svg>
                <div>
                    <h2 class="text-sm font-semibold text-amber-900">Avisos (no bloquean la importación)</h2>
                    <ul class="mt-2 list-inside list-disc space-y-1 text-sm text-amber-800">
                        @foreach ($plan['warnings'] as $warning)
                            <li>{{ $warning }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </section>
    @endif

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-5 py-4">
                    <h2 class="text-sm font-semibold text-slate-800">Resumen del contrato</h2>
                </div>
                <dl class="grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-400">Cliente</dt>
                        <dd class="mt-1 text-sm font-semibold text-slate-800">{{ $cliente['nombre'] }}</dd>
                        <dd class="text-xs text-slate-500">{{ $plan['tipo_label'] }} · {{ $documento ?: 'sin documento' }}</dd>
                        <dd class="mt-1">
                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium {{ $cliente['existente'] ? 'bg-slate-100 text-slate-600' : 'bg-emerald-50 text-emerald-700' }}">
                                {{ $cliente['existente'] ? 'Cliente existente' : 'Cliente nuevo' }}
                            </span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-400">Monto del préstamo</dt>
                        <dd class="mt-1 text-sm font-semibold text-slate-800">{{ $money($contrato['monto']) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-400">Fecha de desembolso</dt>
                        <dd class="mt-1 text-sm font-semibold text-slate-800">{{ $fecha($contrato['fecha_desembolso'] ?? null) }}</dd>
                        @if (($plan['fecha_desembolso_calculada'] ?? false) && ! old('fecha_desembolso'))
                            <dd class="text-xs text-slate-500">Calculada un mes antes de la primera cuota</dd>
                        @endif
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-400">Tasa anual</dt>
                        <dd class="mt-1 text-sm font-semibold text-slate-800">{{ number_format((float) $contrato['tasa_interes_anual'], 2) }} %</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-400">Cuotas</dt>
                        <dd class="mt-1 text-sm font-semibold text-slate-800">{{ $totales['cuotas'] }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-400">Total a pagar</dt>
                        <dd class="mt-1 text-sm font-semibold text-slate-800">{{ $money($contrato['total_a_pagar']) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-400">Interés total</dt>
                        <dd class="mt-1 text-sm font-semibold text-slate-800">{{ $money($contrato['interes_total']) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-400">Capital en cuotas</dt>
                        <dd class="mt-1 text-sm font-semibold text-slate-800">{{ $money($contrato['capital_total']) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-400">Primera fecha</dt>
                        <dd class="mt-1 text-sm font-semibold text-slate-800">{{ $fecha($totales['primera_fecha']) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-400">Última fecha</dt>
                        <dd class="mt-1 text-sm font-semibold text-slate-800">{{ $fecha($totales['ultima_fecha']) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-400">Cuotas pagadas</dt>
                        <dd class="mt-1 text-sm font-semibold text-slate-800">{{ $totales['pagadas'] }} de {{ $totales['cuotas'] }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-400">Abonos extraordinarios</dt>
                        <dd class="mt-1 text-sm font-semibold text-slate-800">{{ $money($totales['abono_extra']) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-400">Concepto</dt>
                        <dd class="mt-1 text-sm text-slate-700">{{ $contrato['observaciones'] ?: '—' }}</dd>
                    </div>
                </dl>
            </section>

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-col gap-1 border-b border-slate-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-800">Cuotas del Excel</h2>
                        <p class="text-xs text-slate-500">Se importan exactamente con estos montos y fechas.</p>
                    </div>
                    <span class="inline-flex w-fit items-center gap-1 rounded-full bg-indigo-50 px-2.5 py-1 text-xs font-medium text-indigo-700">{{ $totales['cuotas'] }} cuota(s)</span>
                </div>

                <div class="max-h-96 overflow-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="sticky top-0 bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-4 py-3">#</th>
                                <th class="px-4 py-3">Vencimiento</th>
                                <th class="px-4 py-3 text-right">Cuota</th>
                                <th class="px-4 py-3 text-right">Interés</th>
                                <th class="px-4 py-3 text-right">Capital</th>
                                <th class="px-4 py-3 text-right">Saldo</th>
                                <th class="px-4 py-3 text-right">Abono extra</th>
                                <th class="px-4 py-3">Estatus</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($plan['rows'] as $row)
                                <tr class="hover:bg-slate-50/70">
                                    <td class="px-4 py-2.5 text-slate-500">{{ $row['numero'] }}</td>
                                    <td class="px-4 py-2.5 text-slate-600">{{ $fecha($row['fecha_vencimiento']) }}</td>
                                    <td class="px-4 py-2.5 text-right font-medium text-slate-800">{{ $money($row['monto']) }}</td>
                                    <td class="px-4 py-2.5 text-right text-slate-500">{{ $money($row['interes']) }}</td>
                                    <td class="px-4 py-2.5 text-right text-slate-500">{{ $money($row['capital']) }}</td>
                                    <td class="px-4 py-2.5 text-right {{ $row['saldo_pendiente'] < 0 ? 'text-rose-600' : 'text-slate-500' }}">{{ $money($row['saldo_pendiente']) }}</td>
                                    <td class="px-4 py-2.5 text-right text-slate-500">{{ $money($row['abono_extra']) }}</td>
                                    <td class="px-4 py-2.5">
                                        <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium {{ $row['pagada'] ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                            {{ $row['pagada'] ? 'Pagada' : 'Pendiente' }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <div class="space-y-6">
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-sm font-semibold text-slate-800">Confirmación</h2>
                <p class="mt-2 text-xs leading-relaxed text-slate-500">
                    Al confirmar se crea el cliente (si es nuevo), el contrato en <strong>Cuentas por cobrar</strong> y sus cuotas.
                    Las {{ $totales['pagadas'] }} cuota(s) marcadas como PAGADO se registran como abonos históricos.
                </p>

                @if ($plan['puede_importar'])
                    <form method="POST" action="{{ route('receivables.import.store') }}" class="mt-4">
                        @csrf
                        <input type="hidden" name="token" value="{{ $plan['token'] }}">

                        <label for="fecha_desembolso" class="block text-xs font-medium uppercase tracking-wide text-slate-400">Fecha de desembolso</label>
                        <input id="fecha_desembolso" name="fecha_desembolso" type="date" required
                            value="{{ old('fecha_desembolso', $contrato['fecha_desembolso'] ?? '') }}"
                            @if ($totales['primera_fecha']) max="{{ $totales['primera_fecha'] }}" @endif
                            class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500">
                        <p class="mt-1 text-xs text-slate-400">
                            @if ($plan['fecha_desembolso_calculada'] ?? false)
                                Se calculó un mes antes de la primera cuota; puedes cambiarla.
                            @else
                                Tomada del Excel; puedes cambiarla.
                            @endif
                            @if ($totales['primera_fecha'])
                                No puede ser posterior al {{ $fecha($totales['primera_fecha']) }}.
                            @endif
                        </p>
                        @if ($errors->has('fecha_desembolso'))
                            <p class="mt-1 text-xs font-medium text-rose-600">{{ $errors->first('fecha_desembolso') }}</p>
                        @endif

                        <button type="submit" class="mt-4 inline-flex w-full items-center justify-center gap-2 rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-500">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>
                            Confirmar e importar
                        </button>
                    </form>
                @else
                    <div class="mt-4 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-medium text-rose-700">
                        Corrige el archivo para poder importar.
                    </div>
                @endif

                <a href="{{ route('receivables.import.create') }}" class="mt-3 inline-flex w-full items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 transition hover:bg-slate-50">
                    Subir otro archivo
                </a>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-sm font-semibold text-slate-800">Datos del cliente que se guardarán</h2>
                <dl class="mt-3 space-y-2 text-sm">
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-slate-500">Nombre</dt>
                        <dd class="text-right font-medium text-slate-800">{{ $cliente['nombre'] }}</dd>
                    </div>
                    @if ($plan['tipo'] === 'natural')
                        <div class="flex items-start justify-between gap-3">
                            <dt class="text-slate-500">DUI</dt>
                            <dd class="text-right font-medium text-slate-800">{{ $cliente['dui'] ?: '—' }}</dd>
                        </div>
                    @else
                        <div class="flex items-start justify-between gap-3">
                            <dt class="text-slate-500">NIT</dt>
                            <dd class="text-right font-medium text-slate-800">{{ $cliente['nit'] ?: '—' }}</dd>
                        </div>
                        <div class="flex items-start justify-between gap-3">
                            <dt class="text-slate-500">NRC</dt>
                            <dd class="text-right font-medium text-slate-800">{{ $cliente['nrc'] ?: '—' }}</dd>
                        </div>
                        <div class="flex items-start justify-between gap-3">
                            <dt class="text-slate-500">Representante legal</dt>
                            <dd class="text-right font-medium text-slate-800">{{ $cliente['representante_legal'] ?: '—' }}</dd>
                        </div>
                    @endif
                </dl>
                <p class="mt-3 text-xs text-slate-400">Si el cliente ya existe se reutiliza su ficha sin modificar los datos.</p>
            </section>
        </div>
    </div>
@endsection
