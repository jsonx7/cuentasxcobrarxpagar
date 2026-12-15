@extends('layouts.app')

@section('title', 'Importar abonos')
@section('heading', 'Importar abonos')
@section('subheading', 'Descarga el listado de cuotas por cobrar, llena los abonos y súbelo para registrarlos en lote.')

@section('content')
    <div class="mb-5 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <a href="{{ route('payments.index') }}" class="inline-flex items-center gap-2 text-sm font-medium text-slate-500 transition hover:text-slate-700">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18"/></svg>
            Volver a abonos
        </a>
    </div>

    @include('payments.partials.import-failures')

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-sm font-semibold text-slate-800">1. Descargar listado de cuotas por cobrar</h2>
                <p class="mt-1 text-xs text-slate-500">El Excel incluye solo cuotas pendientes o vencidas de contratos activos (no Pagos Flexibles) dentro del rango de vencimiento, con el saldo pendiente de cada cuota. Primero aplica el rango para ver el listado y después descarga el archivo.</p>

                <form method="GET" action="{{ route('payments.import.template') }}" class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <label class="block">
                        <span class="mb-1.5 block text-sm font-medium text-slate-700">Vencimiento desde</span>
                        <input type="date" name="desde" value="{{ old('desde', $defaults['desde']) }}" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20">
                    </label>
                    <label class="block">
                        <span class="mb-1.5 block text-sm font-medium text-slate-700">Vencimiento hasta</span>
                        <input type="date" name="hasta" value="{{ old('hasta', $defaults['hasta']) }}" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20">
                    </label>
                    <label class="block xl:col-span-2">
                        <span class="mb-1.5 block text-sm font-medium text-slate-700">Cliente o contrato (opcional)</span>
                        <input type="search" name="q" value="{{ old('q', $defaults['q'] ?? '') }}" placeholder="Buscar por cliente, DUI, NIT o número de contrato..."
                            class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20">
                        <p class="mt-1 text-xs text-slate-500">Si lo dejas vacío, se mostrarán todos los contratos.</p>
                    </label>
                    <div class="flex flex-wrap items-end gap-2 xl:col-span-4">
                        <button type="submit" name="accion" value="preview" formaction="{{ route('payments.import.create') }}" class="inline-flex items-center justify-center gap-2 rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-500">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"/></svg>
                            Filtrar listado
                        </button>
                        <button type="submit" name="accion" value="download" formaction="{{ route('payments.import.template') }}" class="inline-flex items-center justify-center gap-2 rounded-lg border border-emerald-300 bg-emerald-50 px-4 py-2.5 text-sm font-semibold text-emerald-700 transition hover:bg-emerald-100">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>
                            Descargar Excel
                        </button>
                        @if (filled($defaults['q'] ?? null) || filled($defaults['desde'] ?? null) || filled($defaults['hasta'] ?? null))
                            <a href="{{ route('payments.import.create') }}" class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 transition hover:bg-slate-50">
                                Limpiar
                            </a>
                        @endif
                    </div>
                </form>

                <div class="mt-6 border-t border-slate-200 pt-5">
                    <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h3 class="text-sm font-semibold text-slate-800">Listado previo a exportar</h3>
                            <p class="mt-0.5 text-xs text-slate-500">
                                Filtro: <span class="font-medium text-slate-700">{{ filled($defaults['q'] ?? null) ? $defaults['q'] : 'Todos los contratos' }}</span>
                            </p>
                        </div>
                        <p class="text-xs text-slate-500">
                            {{ count($previewRows) }} cuota(s) · Saldo total
                            <span class="font-semibold text-slate-700">${{ number_format((float) ($previewTotal ?? 0), 2) }}</span>
                        </p>
                    </div>

                    @if ($previewRows === [])
                        <p class="mt-4 rounded-lg bg-slate-50 px-4 py-3 text-sm text-slate-500">No hay cuotas pendientes en el rango seleccionado.</p>
                    @else
                        <div class="mt-4 overflow-x-auto">
                            <table class="min-w-full divide-y divide-slate-200 text-sm">
                                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    <tr>
                                        <th class="px-3 py-2">Contrato</th>
                                        <th class="px-3 py-2">Cliente</th>
                                        <th class="px-3 py-2">Documento</th>
                                        <th class="px-3 py-2">Cuota</th>
                                        <th class="px-3 py-2">Vencimiento</th>
                                        <th class="px-3 py-2 text-right">Saldo pendiente</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach ($previewRows as $row)
                                        <tr>
                                            <td class="px-3 py-2 font-medium text-slate-800">{{ $row['contrato_codigo'] ?? '—' }}</td>
                                            <td class="px-3 py-2 text-slate-600">{{ $row['cliente'] ?? '—' }}</td>
                                            <td class="px-3 py-2 font-mono text-xs text-slate-500">{{ $row['documento'] ?? '—' }}</td>
                                            <td class="px-3 py-2 text-slate-600">#{{ $row['cuota_numero'] ?? '—' }}</td>
                                            <td class="px-3 py-2 text-slate-600">{{ $row['fecha_vencimiento_display'] ?? '—' }}</td>
                                            <td class="px-3 py-2 text-right font-medium text-emerald-600">${{ number_format((float) $row['saldo_cuota'], 2) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </section>

            <form method="POST" action="{{ route('payments.import.preview') }}" enctype="multipart/form-data">
                @csrf
                <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h2 class="text-sm font-semibold text-slate-800">2. Subir Excel con abonos</h2>
                    <p class="mt-1 text-xs text-slate-500">Llena las filas a cobrar y deja en blanco el monto de las que no se cobrarán.</p>

                    <div class="mt-4">
                        <label class="block">
                            <span class="mb-1.5 block text-sm font-medium text-slate-700">Archivo Excel</span>
                            <input type="file" name="archivo" accept=".xlsx,.xls" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-indigo-50 file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-indigo-700 hover:file:bg-indigo-100">
                        </label>
                        @error('archivo')
                            <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                        @enderror
                        <p class="mt-2 text-xs text-slate-500">Formatos aceptados: .xlsx o .xls. Máximo {{ round(((int) config('cuentas.import_max_kb', 5120)) / 1024) }} MB. Se leerá la primera hoja.</p>
                    </div>
                </section>

                <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <a href="{{ route('payments.index') }}" class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 transition hover:bg-slate-50">
                        Cancelar
                    </a>
                    <button type="submit" class="inline-flex items-center justify-center gap-2 rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-500">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        Ver vista previa
                    </button>
                </div>
            </form>
        </div>

        <div class="space-y-4">
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-sm font-semibold text-slate-800">Cómo funciona</h2>
                <ol class="mt-3 space-y-3 text-sm text-slate-600">
                    <li class="flex gap-3"><span class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-xs font-semibold text-indigo-700">1</span><span>Aplica el rango de <strong>fecha de vencimiento</strong>, revisa el listado previo y descarga el Excel.</span></li>
                    <li class="flex gap-3"><span class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-xs font-semibold text-indigo-700">2</span><span>Llena <strong>Fecha pago</strong>, <strong>Monto abono</strong> y <strong>Método</strong> en las filas a cobrar. Las demás déjalas sin monto.</span></li>
                    <li class="flex gap-3"><span class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-xs font-semibold text-indigo-700">3</span><span>Sube el archivo, revisa la vista previa y confirma. Las filas válidas se registran y las fallidas se reportan.</span></li>
                </ol>
            </section>

            <section class="rounded-2xl border border-amber-200 bg-amber-50 p-5">
                <h2 class="text-sm font-semibold text-amber-900">Notas importantes</h2>
                <ul class="mt-3 space-y-2 text-xs leading-5 text-amber-800">
                    <li>Solo se listan cuotas <strong>pendientes/vencidas</strong> de contratos activos.</li>
                    <li>No se incluyen contratos en modalidad <strong>Pagos Flexibles</strong>.</li>
                    <li>Este archivo <strong>no registra mora</strong>, solo abonos a cuotas.</li>
                    <li>El monto puede ser mayor al saldo de una cuota: el excedente se aplica a la(s) siguiente(s) cuota(s) pendiente(s) del mismo contrato.</li>
                    <li>El monto no puede superar el saldo pendiente total del contrato.</li>
                    <li>No modifiques la columna <strong>Cuota ID</strong>.</li>
                    <li>Métodos válidos: {{ implode(', ', $metodos) }}.</li>
                </ul>
            </section>
        </div>
    </div>
@endsection
