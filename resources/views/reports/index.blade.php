@extends('layouts.app')

@section('title', 'Reportes')
@section('heading', 'Reportes')
@section('subheading', 'Resumen general de cartera, cobros y pagos del sistema.')

@section('content')
    <div class="mb-8 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <x-stat-card label="Contratos activos" :value="$contratosActivos" hint="Cuentas por cobrar en estado activo" tone="indigo" />
        <x-stat-card label="Cartera total" :value="'$'.number_format($cartera, 2)" hint="Total a pagar de los contratos activos" tone="sky" />
        <x-stat-card label="Cuotas vencidas" :value="$cuotasVencidas" hint="Cuotas pendientes con fecha pasada" tone="rose" />
        <x-stat-card label="Mora pendiente" :value="'$'.number_format($moraPendiente, 2)" hint="Calculada sobre cuotas vencidas o ya pagadas" tone="amber" />
        <x-stat-card label="Cobrado este mes" :value="'$'.number_format($cobradoMes, 2)" hint="Abonos registrados en el mes actual" tone="emerald" />
        <x-stat-card label="Pagado este mes" :value="'$'.number_format($pagadoMes, 2)" hint="Pagos a proveedores registrados en el mes actual" tone="slate" />
    </div>

    <section class="mb-8">
        <div class="mb-4 flex items-center gap-3">
            <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600 ring-1 ring-inset ring-indigo-600/10">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z"/></svg>
            </span>
            <div>
                <h2 class="text-lg font-semibold text-slate-900">Cuentas por cobrar</h2>
                <p class="text-sm text-slate-500">Contratos de clientes, saldos y mora pendiente.</p>
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <a href="{{ route('reports.receivables') }}" class="group rounded-2xl border border-slate-200 bg-white p-6 shadow-sm transition hover:border-indigo-300 hover:shadow-md">
                <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600 ring-1 ring-inset ring-indigo-600/10">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 3v11.25A2.25 2.25 0 006 16.5h12A2.25 2.25 0 0020.25 14.25V3m-16.5 0h16.5M3.75 3a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 003.75 21h16.5A2.25 2.25 0 0022.5 18.75V5.25A2.25 2.25 0 0020.25 3m-16.5 0h16.5M8.25 12h7.5m-7.5 3.75h7.5"/></svg>
                </div>
                <h3 class="mt-4 text-lg font-semibold text-slate-900">Consolidado de cuentas por cobrar</h3>
                <p class="mt-1 text-sm text-slate-500">Contratos con sus montos, abonos y saldos, con filtros y exportación a PDF.</p>
                <span class="mt-4 inline-flex items-center gap-1 text-sm font-medium text-indigo-600 group-hover:text-indigo-700">Ver reporte <span aria-hidden="true">→</span></span>
            </a>

            <a href="{{ route('reports.overdue') }}" class="group rounded-2xl border border-slate-200 bg-white p-6 shadow-sm transition hover:border-rose-300 hover:shadow-md">
                <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-rose-50 text-rose-600 ring-1 ring-inset ring-rose-600/10">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/></svg>
                </div>
                <h3 class="mt-4 text-lg font-semibold text-slate-900">Mora pendiente</h3>
                <p class="mt-1 text-sm text-slate-500">Detalle de cuotas con saldo o mora pendiente, incluso si el préstamo ya está pagado.</p>
                <span class="mt-4 inline-flex items-center gap-1 text-sm font-medium text-rose-600 group-hover:text-rose-700">Ver reporte <span aria-hidden="true">→</span></span>
            </a>

            <a href="{{ route('receivables.upcoming') }}" class="group rounded-2xl border border-slate-200 bg-white p-6 shadow-sm transition hover:border-sky-300 hover:shadow-md">
                <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-sky-50 text-sky-600 ring-1 ring-inset ring-sky-600/10">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"/></svg>
                </div>
                <h3 class="mt-4 text-lg font-semibold text-slate-900">Próximos vencimientos</h3>
                <p class="mt-1 text-sm text-slate-500">Cuotas pendientes con vencimiento desde hoy, ordenadas por fecha y con exportación a PDF.</p>
                <span class="mt-4 inline-flex items-center gap-1 text-sm font-medium text-sky-600 group-hover:text-sky-700">Ver reporte <span aria-hidden="true">→</span></span>
            </a>
        </div>
    </section>

    <section>
        <div class="mb-4 flex items-center gap-3">
            <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-teal-50 text-teal-600 ring-1 ring-inset ring-teal-600/10">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5z"/></svg>
            </span>
            <div>
                <h2 class="text-lg font-semibold text-slate-900">Cuentas por pagar</h2>
                <p class="text-sm text-slate-500">Obligaciones con proveedores, saldos y recordatorios.</p>
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <a href="{{ route('reports.payables') }}" class="group rounded-2xl border border-slate-200 bg-white p-6 shadow-sm transition hover:border-teal-300 hover:shadow-md">
                <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-teal-50 text-teal-600 ring-1 ring-inset ring-teal-600/10">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/></svg>
                </div>
                <h3 class="mt-4 text-lg font-semibold text-slate-900">Consolidado de cuentas por pagar</h3>
                <p class="mt-1 text-sm text-slate-500">Obligaciones con sus montos, pagos y saldos, con filtros y exportación a PDF.</p>
                <span class="mt-4 inline-flex items-center gap-1 text-sm font-medium text-teal-600 group-hover:text-teal-700">Ver reporte <span aria-hidden="true">→</span></span>
            </a>

            <a href="{{ route('payables.upcoming') }}" class="group rounded-2xl border border-slate-200 bg-white p-6 shadow-sm transition hover:border-sky-300 hover:shadow-md">
                <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-sky-50 text-sky-600 ring-1 ring-inset ring-sky-600/10">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"/></svg>
                </div>
                <h3 class="mt-4 text-lg font-semibold text-slate-900">Próximos pagos</h3>
                <p class="mt-1 text-sm text-slate-500">Recordatorios mensuales o trimestrales con fecha desde hoy, con filtros y exportación a PDF.</p>
                <span class="mt-4 inline-flex items-center gap-1 text-sm font-medium text-sky-600 group-hover:text-sky-700">Ver reporte <span aria-hidden="true">→</span></span>
            </a>

            <a href="{{ route('payables.overdue') }}" class="group rounded-2xl border border-slate-200 bg-white p-6 shadow-sm transition hover:border-rose-300 hover:shadow-md">
                <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-rose-50 text-rose-600 ring-1 ring-inset ring-rose-600/10">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z"/></svg>
                </div>
                <h3 class="mt-4 text-lg font-semibold text-slate-900">Pagos vencidos</h3>
                <p class="mt-1 text-sm text-slate-500">Obligaciones abiertas con recordatorio vencido y sus días de atraso.</p>
                <span class="mt-4 inline-flex items-center gap-1 text-sm font-medium text-rose-600 group-hover:text-rose-700">Ver reporte <span aria-hidden="true">→</span></span>
            </a>
        </div>
    </section>
@endsection
