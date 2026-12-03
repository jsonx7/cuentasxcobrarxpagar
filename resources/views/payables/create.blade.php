@extends('layouts.app')

@section('title', 'Nueva obligación por pagar')
@section('heading', 'Nueva obligación por pagar')
@section('subheading', 'Registra el total de la deuda, el tipo de pago y el recordatorio de los abonos.')

@section('content')
    <div class="mx-auto max-w-3xl">
        @if ($suppliers->isEmpty())
            <div class="rounded-2xl border border-amber-200 bg-amber-50 p-6">
                <h2 class="text-sm font-semibold text-amber-900">No hay proveedores activos</h2>
                <p class="mt-1 text-sm text-amber-800">Antes de registrar una obligación debes dar de alta al menos un proveedor activo.</p>
                <a href="{{ route('suppliers.create') }}" class="mt-3 inline-flex items-center gap-2 rounded-lg bg-amber-600 px-3.5 py-2 text-sm font-semibold text-white transition hover:bg-amber-500">
                    Registrar proveedor
                </a>
            </div>
        @else
            <form method="POST" action="{{ route('payables.store') }}" class="space-y-6"
                x-data="{
                    tipoPago: '{{ old('tipo_pago', 'normal') }}',
                    conPrima: {{ old('tiene_prima') || old('tipo_pago') === 'anticipo_bl' ? 'true' : 'false' }},
                }"
                x-init="if (tipoPago === 'anticipo_bl') conPrima = true">
                @csrf

                <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-5 py-4">
                        <h2 class="text-sm font-semibold text-slate-800">Datos de la obligación</h2>
                    </div>

                    <div class="grid gap-5 p-5 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label for="supplier_id" class="block text-sm font-medium text-slate-700">Proveedor <span class="text-rose-500">*</span></label>
                            <select id="supplier_id" name="supplier_id" required
                                class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 shadow-sm outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                                <option value="">Selecciona un proveedor…</option>
                                @foreach ($suppliers as $supplier)
                                    <option value="{{ $supplier->id }}" @selected(old('supplier_id') === (string) $supplier->id)>{{ $supplier->nombre }} — {{ $supplier->documento ?: 'Sin '.$supplier->tipo_documento }}</option>
                                @endforeach
                            </select>
                            <x-input-error name="supplier_id" />
                        </div>

                        <div class="sm:col-span-2">
                            <label for="codigo" class="block text-sm font-medium text-slate-700">Número de obligación <span class="text-slate-400">(opcional)</span></label>
                            <input id="codigo" name="codigo" type="text" maxlength="30" value="{{ old('codigo') }}"
                                class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-sm uppercase text-slate-800 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20"
                                placeholder="Ej. CP-2026-0099">
                            <p class="mt-1 text-xs text-slate-400">Si no lo indicas, el sistema asigna el siguiente código disponible.</p>
                            <x-input-error name="codigo" />
                        </div>

                        <div class="sm:col-span-2">
                            <label for="concepto" class="block text-sm font-medium text-slate-700">Concepto <span class="text-rose-500">*</span></label>
                            <input id="concepto" name="concepto" type="text" maxlength="160" required value="{{ old('concepto') }}"
                                class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20"
                                placeholder="Ej. Factura de materiales de octubre">
                            <x-input-error name="concepto" />
                        </div>

                        <div>
                            <label for="monto" class="block text-sm font-medium text-slate-700">Total de la deuda <span class="text-rose-500">*</span></label>
                            <div class="relative mt-1.5">
                                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm font-medium text-slate-400">$</span>
                                <input id="monto" name="monto" type="number" step="0.01" min="1" required value="{{ old('monto') }}"
                                    class="block w-full rounded-lg border border-slate-300 bg-white py-2 pl-8 pr-3 text-sm text-slate-800 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20"
                                    placeholder="500.00">
                            </div>  
                            <x-input-error name="monto" />
                        </div>

                        <div>
                            <label for="fecha_emision" class="block text-sm font-medium text-slate-700">Fecha de contratación <span class="text-rose-500">*</span></label>
                            <input id="fecha_emision" name="fecha_emision" type="date" required value="{{ old('fecha_emision', now()->toDateString()) }}"
                                class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 shadow-sm outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                            <x-input-error name="fecha_emision" />
                        </div>

                        <div class="sm:col-span-2">
                            <label for="tipo_pago" class="block text-sm font-medium text-slate-700">Tipo de pago <span class="text-rose-500">*</span></label>
                            <select id="tipo_pago" name="tipo_pago" required x-model="tipoPago"
                                @change="if (tipoPago === 'anticipo_bl') conPrima = true"
                                class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 shadow-sm outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                                @foreach ($tiposPago as $valor => $etiqueta)
                                    <option value="{{ $valor }}" @selected(old('tipo_pago', 'normal') === $valor)>{{ $etiqueta }}</option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-xs text-slate-400">Las obligaciones con anticipo y BL registran la prima ahora y calculan el vencimiento cuando llega el documento.</p>
                            <x-input-error name="tipo_pago" />
                        </div>

                        <template x-if="tipoPago === 'normal'">
                            <div class="sm:col-span-2">
                                <div class="grid gap-5 sm:grid-cols-2">
                                    <div>
                                        <label for="fecha_primer_pago" class="block text-sm font-medium text-slate-700">Primera fecha de pago <span class="text-rose-500">*</span></label>
                                        <input id="fecha_primer_pago" name="fecha_primer_pago" type="date" required value="{{ old('fecha_primer_pago', now()->addMonthNoOverflow()->toDateString()) }}"
                                            class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 shadow-sm outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                                        <p class="mt-1 text-xs text-slate-400">El primer recordatorio parte de esta fecha.</p>
                                        <x-input-error name="fecha_primer_pago" />
                                    </div>

                                    <div>
                                        <label for="frecuencia_recordatorio" class="block text-sm font-medium text-slate-700">Frecuencia del recordatorio <span class="text-rose-500">*</span></label>
                                        <select id="frecuencia_recordatorio" name="frecuencia_recordatorio" required
                                            class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 shadow-sm outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                                            @foreach ($frecuencias as $valor => $etiqueta)
                                                <option value="{{ $valor }}" @selected(old('frecuencia_recordatorio', 'mensual') === $valor)>{{ $etiqueta }}</option>
                                            @endforeach
                                        </select>
                                        <p class="mt-1 text-xs text-slate-400">Cada abono normal mueve el recordatorio uno o tres meses.</p>
                                        <x-input-error name="frecuencia_recordatorio" />
                                    </div>
                                </div>
                            </div>
                        </template>

                        <template x-if="tipoPago === 'anticipo_bl'">
                            <div class="sm:col-span-2">
                                <div class="rounded-xl bg-amber-50/70 p-4 ring-1 ring-inset ring-amber-100">
                                    <p class="text-sm font-medium text-amber-900">Recordatorio en espera de BL</p>
                                    <p class="mt-1 text-xs text-amber-800">La obligación queda pausada hasta registrar la fecha del BL. En ese momento se calculará un único vencimiento con el plazo indicado.</p>
                                    <div class="mt-4 max-w-xs">
                                        <label for="plazo_dias_bl" class="block text-sm font-medium text-slate-700">Plazo desde el BL (días) <span class="text-rose-500">*</span></label>
                                        <input id="plazo_dias_bl" name="plazo_dias_bl" type="number" min="1" max="3650" required value="{{ old('plazo_dias_bl', 180) }}"
                                            class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 shadow-sm outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                                        <p class="mt-1 text-xs text-slate-400">Ejemplo: 180 días desde la fecha del BL.</p>
                                        <x-input-error name="plazo_dias_bl" />
                                    </div>
                                </div>
                            </div>
                        </template>

                        <div class="sm:col-span-2 mt-1 border-t border-slate-100 pt-5">
                            <label class="inline-flex cursor-pointer items-start gap-3">
                                <input type="checkbox" name="tiene_prima" value="1" x-model="conPrima"
                                    @click="if (tipoPago === 'anticipo_bl') { conPrima = true; $event.preventDefault(); }"
                                    class="mt-0.5 h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                                <span>
                                    <span class="block text-sm font-medium text-slate-800" x-text="tipoPago === 'anticipo_bl' ? 'Prima o anticipo (obligatoria)' : 'Sí se abonó prima o anticipo'"></span>
                                    <span class="mt-0.5 block text-xs text-slate-500" x-text="tipoPago === 'anticipo_bl' ? 'En una obligación con BL la prima es obligatoria.' : 'Se registrará como un pago con concepto «Prima»'"></span>
                                </span>
                            </label>
                            <x-input-error name="tiene_prima" />
                        </div>

                        <div x-show="conPrima" x-cloak class="sm:col-span-2">
                            <div class="grid gap-5 rounded-xl bg-indigo-50/60 p-4 ring-1 ring-inset ring-indigo-100 sm:grid-cols-2">
                                <div>
                                    <label for="monto_prima" class="block text-sm font-medium text-slate-700">Monto de la prima <span class="text-rose-500">*</span></label>
                                    <div class="relative mt-1.5">
                                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm font-medium text-slate-400">$</span>
                                        <input id="monto_prima" name="monto_prima" type="number" step="0.01" min="0.01" value="{{ old('monto_prima') }}"
                                            class="block w-full rounded-lg border border-slate-300 bg-white py-2 pl-8 pr-3 text-sm text-slate-800 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20"
                                            placeholder="0.00">
                                    </div>
                                    <x-input-error name="monto_prima" />
                                </div>

                                <div>
                                    <label for="fecha_prima" class="block text-sm font-medium text-slate-700">Fecha en que se abonó <span class="text-rose-500">*</span></label>
                                    <input id="fecha_prima" name="fecha_prima" type="date" value="{{ old('fecha_prima', now()->toDateString()) }}"
                                        class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 shadow-sm outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                                    <x-input-error name="fecha_prima" />
                                </div>
                            </div>
                        </div>

                        <div class="sm:col-span-2">
                            <label for="observaciones" class="block text-sm font-medium text-slate-700">Observaciones</label>
                            <textarea id="observaciones" name="observaciones" rows="3" maxlength="2000"
                                class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20"
                                placeholder="Referencias, condiciones del pago…">{{ old('observaciones') }}</textarea>
                            <x-input-error name="observaciones" />
                        </div>
                    </div>
                </section>

                <div class="flex flex-col gap-2 sm:flex-row sm:justify-end">
                    <a href="{{ route('payables.index') }}" class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 transition hover:bg-slate-50">
                        Cancelar
                    </a>
                    <button type="submit" class="inline-flex items-center justify-center gap-2 rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-500">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>
                        Registrar obligación
                    </button>
                </div>
            </form>
        @endif
    </div>
@endsection
