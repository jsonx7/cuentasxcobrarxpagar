@extends('layouts.app')

@section('title', 'Obligación '.$payable->codigo)

@section('content')
    @php($user = auth()->user())

    <div x-data="payablePaymentModal({
        today: '{{ now()->toDateString() }}',
        defaultMethod: 'efectivo',
        concepto: @js($payable->concepto),
        maxFacturaKb: {{ (int) config('cuentas.factura_max_kb', 10240) }},
    })">
        <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <a href="{{ route('payables.index') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-slate-500 transition hover:text-indigo-600">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18"/></svg>
                Volver a cuentas por pagar
            </a>

            <div class="flex flex-wrap gap-2">
                <a href="{{ route('payables.pdf', $payable) }}" class="inline-flex items-center gap-2 rounded-lg border border-teal-300 bg-teal-50 px-3.5 py-2.5 text-sm font-medium text-teal-700 transition hover:bg-teal-100">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/></svg>
                    Estado de cuenta en PDF
                </a>

                @if ($user?->canWrite() && ! $payable->isCancelado() && ! $payable->isPagado())
                    <button type="button" @click="show()" class="inline-flex items-center gap-2 rounded-lg bg-emerald-500 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-400">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                        Registrar pago
                    </button>
                @endif

                @if ($user?->canWrite() && $payable->estaEnEsperaDeBl() && ! $payable->isCancelado() && ! $payable->isPagado())
                    <div x-data="{ openBl: false }">
                        <button type="button" @click="openBl = true" class="inline-flex items-center gap-2 rounded-lg border border-amber-300 bg-amber-50 px-4 py-2.5 text-sm font-semibold text-amber-800 transition hover:bg-amber-100">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            Registrar BL
                        </button>

                        <div x-show="openBl" x-cloak class="fixed inset-0 z-[70] flex items-center justify-center p-4" role="dialog" aria-modal="true">
                            <div class="absolute inset-0 bg-slate-950/60 backdrop-blur-sm" @click="openBl = false"></div>
                            <div class="relative w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
                                <h3 class="text-lg font-semibold text-slate-900">Registrar BL</h3>
                                <p class="mt-1 text-sm text-slate-500">Al registrar el BL se calculará el vencimiento único de la obligación {{ $payable->codigo }}.</p>
                                <form method="POST" action="{{ route('payables.bl', $payable) }}" class="mt-5 space-y-4">
                                    @csrf
                                    <div>
                                        <label for="fecha_bl" class="block text-sm font-medium text-slate-700">Fecha del BL <span class="text-rose-500">*</span></label>
                                        <input id="fecha_bl" name="fecha_bl" type="date" required value="{{ old('fecha_bl', now()->toDateString()) }}"
                                            class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                                        @error('fecha_bl')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                                    </div>
                                    <div>
                                        <label for="plazo_dias_bl_modal" class="block text-sm font-medium text-slate-700">Plazo desde el BL (días) <span class="text-rose-500">*</span></label>
                                        <input id="plazo_dias_bl_modal" name="plazo_dias_bl" type="number" min="1" max="3650" required value="{{ old('plazo_dias_bl', $payable->plazo_dias_bl ?? 180) }}"
                                            class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                                        @error('plazo_dias_bl')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                                    </div>
                                    <div class="flex justify-end gap-2">
                                        <button type="button" @click="openBl = false" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-50">Volver</button>
                                        <button type="submit" class="rounded-lg bg-amber-600 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-700">Registrar BL</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                @endif

                @if ($user?->canWrite() && ! $payable->isCancelado() && ! $payable->isPagado())
                    <div x-data="{ open: false }">
                        <button type="button" @click="open = true" class="inline-flex items-center gap-2 rounded-lg border border-amber-300 bg-white px-4 py-2.5 text-sm font-medium text-amber-700 transition hover:bg-amber-50">Cancelar obligación</button>
                        <div x-show="open" x-cloak class="fixed inset-0 z-[70] flex items-center justify-center p-4" role="dialog" aria-modal="true">
                            <div class="absolute inset-0 bg-slate-950/60 backdrop-blur-sm" @click="open = false"></div>
                            <div class="relative w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
                                <h3 class="text-lg font-semibold text-slate-900">Cancelar obligación</h3>
                                <p class="mt-1 text-sm text-slate-500">La obligación {{ $payable->codigo }} quedará cancelada. Esta acción no se puede deshacer.</p>
                                <form method="POST" action="{{ route('payables.cancel', $payable) }}" class="mt-5 space-y-4">
                                    @csrf
                                    <div>
                                        <label for="motivo-cancelacion" class="block text-sm font-medium text-slate-700">Motivo (opcional)</label>
                                        <textarea id="motivo-cancelacion" name="motivo" rows="3" maxlength="500" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></textarea>
                                    </div>
                                    <div class="flex justify-end gap-2">
                                        <button type="button" @click="open = false" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-50">Volver</button>
                                        <button type="submit" class="rounded-lg bg-amber-600 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-700">Cancelar obligación</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                @endif

                @if ($user?->canWrite())
                    <form method="POST" action="{{ route('payables.destroy', $payable) }}" onsubmit="return confirm('¿Eliminar la obligación y sus pagos? Esta acción no se puede deshacer.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="inline-flex items-center gap-2 rounded-lg border border-rose-300 bg-white px-4 py-2.5 text-sm font-medium text-rose-700 transition hover:bg-rose-50">Eliminar</button>
                    </form>
                @endif
            </div>
        </div>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="bg-gradient-to-r from-slate-900 to-indigo-950 px-6 py-6 text-white">
                <div class="flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-xs font-semibold uppercase tracking-wider text-indigo-300">{{ $payable->codigo }}</span>
                            <x-status-badge :status="$payable->estado" class="!bg-white/10 !text-white !ring-white/20" />
                        </div>
                        <h2 class="mt-2 text-2xl font-semibold tracking-tight"><x-money :value="$payable->monto" /></h2>
                        <p class="mt-1 text-sm text-slate-400">{{ $payable->supplier->nombre }} · {{ $payable->concepto }}</p>
                    </div>
                    <div class="grid grid-cols-2 gap-4 text-right sm:grid-cols-3">
                        <div>
                            <p class="text-xs uppercase tracking-wide text-slate-400">Pagado</p>
                            <p class="mt-1 font-semibold text-emerald-300"><x-money :value="$payable->total_pagado" /></p>
                        </div>
                        <div>
                            <p class="text-xs uppercase tracking-wide text-slate-400">Saldo</p>
                            <p class="mt-1 font-semibold text-white"><x-money :value="$payable->saldo_pendiente" /></p>
                        </div>
                        <div class="col-span-2 sm:col-span-1">
                            <p class="text-xs uppercase tracking-wide text-slate-400">Próximo pago</p>
                            <p class="mt-1 font-semibold text-white">
                                @if ($payable->estaEnEsperaDeBl())
                                    En espera de BL
                                @else
                                    {{ $payable->fecha_proxima_pago?->format('d/m/Y') ?? '—' }}
                                @endif
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid gap-6 border-b border-slate-100 p-6 md:grid-cols-2">
                <div>
                    <h3 class="text-sm font-semibold uppercase tracking-wide text-slate-500">Detalle</h3>
                    <dl class="mt-3 space-y-2 text-sm">
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">Proveedor</dt><dd class="font-medium text-slate-800">{{ $payable->supplier->nombre }}</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">Concepto</dt><dd class="text-right font-medium text-slate-800">{{ $payable->concepto }}</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">Fecha de emisión</dt><dd class="font-medium text-slate-800">{{ $payable->fecha_emision?->format('d/m/Y') }}</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">Tipo de pago</dt><dd class="font-medium text-slate-800">{{ $payable->tipo_pago?->label() ?? 'Crédito normal' }}</dd></div>
                        @if ($payable->isAnticipoBl())
                            <div class="flex justify-between gap-4"><dt class="text-slate-500">Fecha del BL</dt><dd class="font-medium text-slate-800">{{ $payable->fecha_bl?->format('d/m/Y') ?? 'En espera' }}</dd></div>
                            <div class="flex justify-between gap-4"><dt class="text-slate-500">Plazo desde el BL</dt><dd class="font-medium text-slate-800">{{ $payable->plazo_dias_bl }} días</dd></div>
                            <div class="flex justify-between gap-4"><dt class="text-slate-500">Vencimiento</dt><dd class="font-medium text-slate-800">{{ $payable->fecha_vencimiento?->format('d/m/Y') ?? '—' }}</dd></div>
                        @else
                            <div class="flex justify-between gap-4"><dt class="text-slate-500">Primera fecha de pago</dt><dd class="font-medium text-slate-800">{{ $payable->fecha_primer_pago?->format('d/m/Y') ?? '—' }}</dd></div>
                            <div class="flex justify-between gap-4"><dt class="text-slate-500">Frecuencia del recordatorio</dt><dd class="font-medium text-slate-800">{{ $payable->frecuencia_recordatorio?->label() ?? 'Mensual' }}</dd></div>
                        @endif
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">Registrado por</dt><dd class="font-medium text-slate-800">{{ $payable->creator?->name ?? '—' }}</dd></div>
                    </dl>
                </div>
                <div>
                    <h3 class="text-sm font-semibold uppercase tracking-wide text-slate-500">Observaciones</h3>
                    <p class="mt-3 whitespace-pre-line text-sm text-slate-700">{{ $payable->observaciones ?: 'Sin observaciones.' }}</p>
                </div>
            </div>

            <div class="border-b border-slate-100 p-6">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h3 class="text-sm font-semibold uppercase tracking-wide text-slate-500">Próxima fecha de pago</h3>
                        <p class="mt-1 text-xs text-slate-400">
                            @if ($payable->estaEnEsperaDeBl())
                                La obligación está en espera de BL. Al registrarlo se calculará un vencimiento único con el plazo indicado.
                            @elseif ($payable->isAnticipoBl())
                                Vencimiento único: fecha del BL más {{ $payable->plazo_dias_bl }} días. Los abonos no mueven la fecha. Sin intereses ni mora.
                            @else
                                Cada abono mueve el recordatorio {{ $payable->frecuencia_recordatorio?->months() === 3 ? 'tres meses' : 'un mes' }}. La prima es un anticipo y no lo mueve. Sin intereses ni mora.
                            @endif
                        </p>
                    </div>
                    @if ($payable->estaEnEsperaDeBl())
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-1 text-xs font-medium text-amber-700 ring-1 ring-inset ring-amber-200">
                            En espera de BL
                        </span>
                    @elseif ($payable->fecha_proxima_pago)
                        <span @class([
                            'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium ring-1 ring-inset',
                            'bg-rose-50 text-rose-700 ring-rose-200' => $payable->recordatorio_vencido,
                            'bg-indigo-50 text-indigo-700 ring-indigo-200' => ! $payable->recordatorio_vencido,
                        ])>
                            {{ $payable->fecha_proxima_pago->format('d/m/Y') }}
                            @if ($payable->recordatorio_vencido)
                                · Vencido
                            @endif
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700 ring-1 ring-inset ring-emerald-200">
                            Sin pagos pendientes
                        </span>
                    @endif
                </div>

                <dl class="mt-4 grid gap-4 sm:grid-cols-3">
                    <div class="rounded-xl bg-slate-50 p-4">
                        <dt class="text-xs uppercase tracking-wide text-slate-500">Total de la deuda</dt>
                        <dd class="mt-1 text-lg font-semibold text-slate-900"><x-money :value="$payable->monto" /></dd>
                    </div>
                    <div class="rounded-xl bg-slate-50 p-4">
                        <dt class="text-xs uppercase tracking-wide text-slate-500">Abonos registrados</dt>
                        <dd class="mt-1 text-lg font-semibold text-slate-900">{{ $payable->abonos_registrados }}</dd>
                    </div>
                    <div class="rounded-xl bg-slate-50 p-4">
                        <dt class="text-xs uppercase tracking-wide text-slate-500">Saldo pendiente</dt>
                        <dd class="mt-1 text-lg font-semibold text-rose-600"><x-money :value="$payable->saldo_pendiente" /></dd>
                    </div>
                </dl>
            </div>

            <div class="p-6">
                <h3 class="text-sm font-semibold uppercase tracking-wide text-slate-500">Historial de pagos</h3>
                <div class="mt-3 overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Fecha</th>
                                <th class="px-4 py-3 text-right">Monto</th>
                                <th class="px-4 py-3">Concepto</th>
                                <th class="px-4 py-3">Método</th>
                                <th class="px-4 py-3">Referencia</th>
                                <th class="px-4 py-3">Factura</th>
                                <th class="px-4 py-3">Registrado por</th>
                                <th class="px-4 py-3 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($payable->payments as $pago)
                                <tr>
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $pago->fecha_pago?->format('d/m/Y') }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right font-medium text-slate-800"><x-money :value="$pago->monto" /></td>
                                    <td class="px-4 py-3 text-slate-600">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span>{{ $pago->concepto ?: '—' }}</span>
                                            @if ($pago->es_prima)
                                                <span class="inline-flex rounded-full bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-700 ring-1 ring-inset ring-indigo-200">Prima</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 text-slate-600">{{ $pago->metodo->label() }}</td>
                                    <td class="px-4 py-3 text-slate-600">{{ $pago->referencia ?: '—' }}</td>
                                    <td class="px-4 py-3">
                                        @if ($pago->tieneFactura())
                                            <a href="{{ route('payable-payments.factura.show', $pago) }}" target="_blank" rel="noopener"
                                                class="inline-flex items-center gap-1 text-xs font-medium text-indigo-600 hover:text-indigo-800">
                                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/></svg>
                                                Ver factura
                                            </a>
                                        @else
                                            <span class="text-slate-400">—</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-slate-600">{{ $pago->user?->name ?? '—' }}</td>
                                    <td class="px-4 py-3 text-right">
                                        @if ($user?->canWrite())
                                            <div class="flex flex-wrap items-center justify-end gap-2">
                                                <button type="button"
                                                    @click="openInvoice($el.dataset)"
                                                    data-action="{{ route('payable-payments.factura.store', $pago) }}"
                                                    data-label="{{ $pago->concepto ?: 'Pago del '.$pago->fecha_pago?->format('d/m/Y') }}"
                                                    data-replace="{{ $pago->tieneFactura() ? '1' : '0' }}"
                                                    class="text-xs font-medium text-indigo-600 hover:text-indigo-700">
                                                    {{ $pago->tieneFactura() ? 'Reemplazar' : 'Adjuntar' }}
                                                </button>

                                                @if ($pago->tieneFactura())
                                                    <form method="POST" action="{{ route('payable-payments.factura.destroy', $pago) }}" onsubmit="return confirm('¿Quitar la factura de este pago?')">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="text-xs font-medium text-amber-600 hover:text-amber-700">Quitar</button>
                                                    </form>
                                                @endif

                                                <form method="POST" action="{{ route('payable-payments.destroy', $pago) }}" onsubmit="return confirm('¿Eliminar este pago?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="text-xs font-medium text-rose-600 hover:text-rose-700">Eliminar</button>
                                                </form>
                                            </div>
                                        @else
                                            <span class="text-slate-400">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="px-4 py-6 text-center text-sm text-slate-500">No hay pagos registrados para esta obligación.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        @if ($user?->canWrite() && ! $payable->isCancelado() && ! $payable->isPagado())
            <div x-show="open" x-cloak class="fixed inset-0 z-[70] flex items-end justify-center p-0 sm:items-center sm:p-4 no-print" role="dialog" aria-modal="true" aria-labelledby="payable-payment-modal-title">
                <div class="absolute inset-0 bg-slate-950/60 backdrop-blur-sm" @click="close()"></div>

                <div class="relative flex max-h-[90vh] w-full max-w-lg flex-col overflow-hidden rounded-t-2xl bg-white shadow-2xl sm:rounded-2xl">
                    <div class="flex items-start justify-between gap-4 border-b border-slate-100 bg-slate-50/80 px-6 py-4">
                        <div class="flex items-start gap-3">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-500/10 text-emerald-600">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z"/></svg>
                            </span>
                            <div>
                                <h3 id="payable-payment-modal-title" class="text-base font-semibold text-slate-900">Registrar pago</h3>
                                <p class="text-xs text-slate-500">Saldo pendiente: <span class="font-semibold text-slate-700"><x-money :value="$payable->saldo_pendiente" /></span></p>
                            </div>
                        </div>
                        <button type="button" class="rounded-lg p-2 text-slate-400 transition hover:bg-slate-200 hover:text-slate-600" @click="close()" aria-label="Cerrar">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <form method="POST" action="{{ route('payable-payments.store', $payable) }}" enctype="multipart/form-data" class="flex min-h-0 flex-1 flex-col">
                        @csrf

                        <div class="min-h-0 flex-1 space-y-5 overflow-y-auto px-6 py-5">
                            <section>
                                <div class="mb-3 flex items-center gap-2">
                                    <span class="flex h-5 w-5 items-center justify-center rounded-full bg-indigo-600 text-[10px] font-bold text-white">1</span>
                                    <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Datos del pago</h4>
                                </div>
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <label for="payable-monto-pago" class="block text-sm font-medium text-slate-700">Monto a pagar <span class="text-rose-500">*</span></label>
                                        <div class="relative mt-1.5">
                                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm font-medium text-slate-400">$</span>
                                            <input id="payable-monto-pago" name="monto" type="number" step="0.01" min="0.01" x-model.number="monto" x-ref="montoInput" required
                                                class="block w-full rounded-lg border border-slate-300 bg-white py-2 pl-8 pr-3 text-sm text-slate-800 shadow-sm outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                                        </div>
                                        @error('monto')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                                    </div>

                                    <div>
                                        <label for="payable-fecha-pago" class="block text-sm font-medium text-slate-700">Fecha de pago <span class="text-rose-500">*</span></label>
                                        <input id="payable-fecha-pago" name="fecha_pago" type="date" x-model="fecha" required
                                            class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 shadow-sm outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                                        @error('fecha_pago')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                                    </div>

                                    <div class="sm:col-span-2">
                                        <label for="payable-concepto-pago" class="block text-sm font-medium text-slate-700">Concepto del pago <span class="text-rose-500">*</span></label>
                                        <input id="payable-concepto-pago" name="concepto" type="text" x-model="concepto" maxlength="160" required
                                            class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20"
                                            placeholder="Ej. Pago factura de octubre">
                                        @error('concepto')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                                    </div>

                                    <div class="sm:col-span-2">
                                        <label for="payable-metodo-pago" class="block text-sm font-medium text-slate-700">Método de pago <span class="text-rose-500">*</span></label>
                                        <select id="payable-metodo-pago" name="metodo" x-model="metodo" required
                                            class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 shadow-sm outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                                            @foreach ($metodosPago as $valor => $etiqueta)
                                                <option value="{{ $valor }}">{{ $etiqueta }}</option>
                                            @endforeach
                                        </select>
                                        @error('metodo')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                                    </div>
                                </div>
                            </section>

                            <section>
                                <div class="mb-3 flex items-center gap-2">
                                    <span class="flex h-5 w-5 items-center justify-center rounded-full bg-indigo-600 text-[10px] font-bold text-white">2</span>
                                    <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Detalles adicionales</h4>
                                </div>
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <label for="payable-referencia-pago" class="block text-sm font-medium text-slate-700">Referencia</label>
                                        <input id="payable-referencia-pago" name="referencia" type="text" x-model="referencia" maxlength="80"
                                            class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20"
                                            placeholder="Número de recibo, boleta o transferencia">
                                        @error('referencia')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                                    </div>
                                    <div>
                                        <label for="payable-notas-pago" class="block text-sm font-medium text-slate-700">Notas</label>
                                        <input id="payable-notas-pago" name="notas" type="text" x-model="notas" maxlength="500"
                                            class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20"
                                            placeholder="Observación opcional del pago…">
                                        @error('notas')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                                    </div>

                                    <div class="sm:col-span-2">
                                        <label for="payable-factura-pago" class="block text-sm font-medium text-slate-700">
                                            Factura PDF <span class="text-xs font-normal text-slate-400">(opcional)</span>
                                        </label>
                                        <input id="payable-factura-pago" name="factura" type="file" accept="application/pdf" x-ref="facturaInput" @change="validateInvoice($event)"
                                            class="mt-1.5 block w-full cursor-pointer rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-indigo-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-indigo-700 hover:file:bg-indigo-100">
                                        <p class="mt-1 text-xs text-slate-400">Máximo 10 MB. Solo PDF.</p>
                                        <p x-show="facturaError" x-text="facturaError" class="mt-1 text-xs text-rose-600"></p>
                                        @error('factura')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                                    </div>
                                </div>
                            </section>
                        </div>

                        <div class="shrink-0 border-t border-slate-100 bg-white px-6 py-4">
                            <div class="flex flex-col gap-3 rounded-xl bg-indigo-50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                                <div class="text-sm text-indigo-900">
                                    <p>Saldo pendiente: <strong><x-money :value="$payable->saldo_pendiente" /></strong></p>
                                    <p class="text-xs text-indigo-700">Monto a registrar: <strong class="text-base" x-text="money(monto || 0)"></strong></p>
                                </div>
                                <button type="submit" class="inline-flex items-center justify-center gap-2 rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-500">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>
                                    Registrar pago
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        @if ($user?->canWrite())
            <div x-show="invoiceOpen" x-cloak class="fixed inset-0 z-[70] flex items-end justify-center p-0 sm:items-center sm:p-4 no-print" role="dialog" aria-modal="true" aria-labelledby="payable-invoice-modal-title">
                <div class="absolute inset-0 bg-slate-950/60 backdrop-blur-sm" @click="closeInvoice()"></div>

                <div class="relative w-full max-w-md overflow-hidden rounded-t-2xl bg-white shadow-2xl sm:rounded-2xl">
                    <div class="flex items-start justify-between gap-4 border-b border-slate-100 bg-slate-50/80 px-6 py-4">
                        <div class="flex items-start gap-3">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-indigo-500/10 text-indigo-600">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/></svg>
                            </span>
                            <div>
                                <h3 id="payable-invoice-modal-title" class="text-base font-semibold text-slate-900" x-text="invoiceReplace ? 'Reemplazar factura' : 'Adjuntar factura'"></h3>
                                <p class="text-xs text-slate-500">Pago: <span class="font-semibold text-slate-700" x-text="invoicePayment"></span></p>
                            </div>
                        </div>
                        <button type="button" class="rounded-lg p-2 text-slate-400 transition hover:bg-slate-200 hover:text-slate-600" @click="closeInvoice()" aria-label="Cerrar">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <form method="POST" :action="invoiceAction" enctype="multipart/form-data" class="space-y-4 px-6 py-5">
                        @csrf

                        <div>
                            <label for="payable-factura-adjunta" class="block text-sm font-medium text-slate-700">Archivo PDF <span class="text-rose-500">*</span></label>
                            <input id="payable-factura-adjunta" name="factura" type="file" accept="application/pdf" required x-ref="invoiceInput" @change="validateInvoice($event)"
                                class="mt-1.5 block w-full cursor-pointer rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-indigo-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-indigo-700 hover:file:bg-indigo-100">
                            <p class="mt-1 text-xs text-slate-400">Máximo 10 MB. Solo PDF.</p>
                            <p x-show="facturaError" x-text="facturaError" class="mt-1 text-xs text-rose-600"></p>
                            @error('factura')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                        </div>

                        <div class="flex justify-end gap-2">
                            <button type="button" @click="closeInvoice()" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-50">Volver</button>
                            <button type="submit" class="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-indigo-500">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>
                                <span x-text="invoiceReplace ? 'Reemplazar factura' : 'Guardar factura'"></span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    </div>
@endsection
