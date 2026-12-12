@extends('layouts.app')

@section('title', 'Importar plan de pagos')
@section('heading', 'Importar plan de pagos')
@section('subheading', 'Sube el Excel de un cliente y crea el contrato por cobrar con sus cuotas tal como están.')

@section('content')
    <div class="mb-5">
        <a href="{{ route('receivables.index') }}" class="inline-flex items-center gap-2 text-sm font-medium text-slate-500 transition hover:text-slate-700">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18"/></svg>
            Volver a cuentas por cobrar
        </a>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <form method="POST" action="{{ route('receivables.import.preview') }}" enctype="multipart/form-data" x-data="{ tipo: '{{ old('tipo', 'natural') }}' }">
                @csrf

                <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-5 py-4">
                        <h2 class="text-sm font-semibold text-slate-800">1. Tipo de cliente</h2>
                        <p class="text-xs text-slate-500">La hoja del Excel toma el nombre y el documento de la persona.</p>
                    </div>

                    <div class="grid gap-3 p-5 sm:grid-cols-2">
                        <label class="cursor-pointer">
                            <input type="radio" name="tipo" value="{{ \App\Enums\ClientType::Natural->value }}" x-model="tipo" class="peer sr-only">
                            <div class="h-full rounded-xl border border-slate-200 px-4 py-3 transition peer-checked:border-indigo-500 peer-checked:bg-indigo-50 peer-checked:ring-1 peer-checked:ring-indigo-500">
                                <p class="text-sm font-semibold text-slate-800">Persona natural</p>
                                <p class="mt-1 text-xs leading-relaxed text-slate-500">El Excel debe traer el DUI. Si no lo trae, la importación se detiene.</p>
                            </div>
                        </label>

                        <label class="cursor-pointer">
                            <input type="radio" name="tipo" value="{{ \App\Enums\ClientType::Juridica->value }}" x-model="tipo" class="peer sr-only">
                            <div class="h-full rounded-xl border border-slate-200 px-4 py-3 transition peer-checked:border-indigo-500 peer-checked:bg-indigo-50 peer-checked:ring-1 peer-checked:ring-indigo-500">
                                <p class="text-sm font-semibold text-slate-800">Persona jurídica</p>
                                <p class="mt-1 text-xs leading-relaxed text-slate-500">Si el Excel no trae NIT, NRC ni representante legal, se usan datos provisionales editables.</p>
                            </div>
                        </label>

                        <div class="sm:col-span-2">
                            <x-input-error name="tipo" />
                        </div>
                    </div>
                </section>

                <section class="mt-6 rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-5 py-4">
                        <h2 class="text-sm font-semibold text-slate-800">2. Archivo Excel</h2>
                        <p class="text-xs text-slate-500">Solo se importa la primera hoja del libro. Tamaño máximo 5 MB.</p>
                    </div>

                    <div class="p-5">
                        <label for="archivo" class="block text-sm font-medium text-slate-700">Plan de pagos <span class="text-rose-500">*</span></label>
                        <input id="archivo" name="archivo" type="file" accept=".xlsx,.xls" required
                            class="mt-1.5 block w-full cursor-pointer rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 shadow-sm file:mr-3 file:rounded-md file:border-0 file:bg-slate-100 file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-slate-700 hover:file:bg-slate-200">
                        <p class="mt-2 text-xs text-slate-400">Si no tienes el formato, descarga la plantilla y complétala. El capital total de las cuotas no puede superar el monto del préstamo.</p>
                        <x-input-error name="archivo" />
                    </div>

                    <div class="flex flex-col gap-2 border-t border-slate-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                        <a href="{{ route('receivables.import.template') }}" class="inline-flex items-center gap-2 text-sm font-medium text-indigo-600 transition hover:text-indigo-700">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>
                            Descargar plantilla
                        </a>

                        <div class="flex flex-col gap-2 sm:flex-row">
                            <a href="{{ route('receivables.index') }}" class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 transition hover:bg-slate-50">Cancelar</a>
                            <button type="submit" class="inline-flex items-center justify-center gap-2 rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-500">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                Ver vista previa
                            </button>
                        </div>
                    </div>
                </section>
            </form>
        </div>

        <div class="space-y-6">
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-sm font-semibold text-slate-800">Qué lee del Excel</h2>
                <ul class="mt-3 space-y-2 text-xs leading-relaxed text-slate-500">
                    <li class="flex gap-2"><span class="mt-0.5 text-indigo-500">•</span> <span><strong class="text-slate-700">NOMBRE:</strong>, <strong class="text-slate-700">DUI:</strong> y <strong class="text-slate-700">EN CONCEPTO DE:</strong> en cualquier celda.</span></li>
                    <li class="flex gap-2"><span class="mt-0.5 text-indigo-500">•</span> <span><strong class="text-slate-700">Tasa de interés (año)</strong>, <strong class="text-slate-700">Tiempo (meses)</strong> y <strong class="text-slate-700">Monto del préstamo</strong>.</span></li>
                    <li class="flex gap-2"><span class="mt-0.5 text-indigo-500">•</span> <span>Opcionales: <strong class="text-slate-700">NIT:</strong>, <strong class="text-slate-700">NRC:</strong>, <strong class="text-slate-700">REPRESENTANTE LEGAL:</strong> y <strong class="text-slate-700">FECHA DE DESEMBOLSO:</strong>.</span></li>
                    <li class="flex gap-2"><span class="mt-0.5 text-indigo-500">•</span> <span>La tabla de cuotas: fecha de pago, número de cuota, valor, interés, capital, capital pendiente, abono extraordinario y estatus.</span></li>
                    <li class="flex gap-2"><span class="mt-0.5 text-indigo-500">•</span> <span>Las cuotas <strong class="text-slate-700">PAGADO</strong> se registran como abonos históricos con la fecha de vencimiento.</span></li>
                </ul>
            </section>

            <section class="rounded-2xl border border-amber-200 bg-amber-50 p-5">
                <h2 class="text-sm font-semibold text-amber-900">Antes de importar</h2>
                <ul class="mt-3 space-y-2 text-xs leading-relaxed text-amber-800">
                    <li class="flex gap-2"><span class="mt-0.5">•</span> Las cuotas se guardan <strong>tal como están en el Excel</strong>: no se recalculan.</li>
                    <li class="flex gap-2"><span class="mt-0.5">•</span> El capital de las cuotas no puede superar el monto del préstamo.</li>
                    <li class="flex gap-2"><span class="mt-0.5">•</span> Si el cliente ya existe (DUI o NIT), se reutiliza su ficha.</li>
                    <li class="flex gap-2"><span class="mt-0.5">•</span> Se avisa de cualquier diferencia, pero solo los errores bloquean la importación.</li>
                </ul>
            </section>
        </div>
    </div>
@endsection
