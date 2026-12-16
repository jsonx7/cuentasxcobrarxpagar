<?php

namespace App\Http\Controllers;

use App\Enums\PaymentFrequency;
use App\Enums\PaymentMethod;
use App\Enums\ReceivableModality;
use App\Enums\ReceivablePlanType;
use App\Enums\ReceivableStatus;
use App\Http\Requests\StoreReceivableRequest;
use App\Models\Client;
use App\Models\Installment;
use App\Models\Payment;
use App\Models\Receivable;
use App\Services\MoraService;
use App\Services\ReceivableService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class ReceivableController extends Controller
{
    public function index(Request $request): View
    {
        $filtros = $request->only(['q', 'estado', 'frecuencia']);
        $base = $this->filteredQuery($request);

        $totales = (clone $base)
            ->selectRaw('COUNT(*) as cantidad, COALESCE(SUM(monto), 0) as monto, COALESCE(SUM(total_a_pagar), 0) as total')
            ->first();

        $pagado = (float) Payment::query()
            ->whereIn('receivable_id', (clone $base)->select('receivables.id'))
            ->sum('monto');

        $receivables = $base
            ->with('client')
            ->withSum('payments', 'monto')
            ->latest('fecha_desembolso')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('receivables.index', [
            'receivables' => $receivables,
            'filtros' => $filtros,
            'totales' => [
                'cantidad' => (int) ($totales->cantidad ?? 0),
                'monto' => (float) ($totales->monto ?? 0),
                'total' => (float) ($totales->total ?? 0),
                'pagado' => $pagado,
                'saldo' => max((float) ($totales->total ?? 0) - $pagado, 0),
            ],
            'frecuencias' => PaymentFrequency::options(),
            'estados' => ReceivableStatus::options(),
        ]);
    }

    public function upcoming(Request $request): View
    {
        $data = $this->upcomingData($request);

        $perPage = 15;
        $pagina = max((int) $request->integer('page', 1), 1);
        $cuotas = new LengthAwarePaginator(
            $data['cuotas']->forPage($pagina, $perPage)->values(),
            $data['cuotas']->count(),
            $perPage,
            $pagina,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return view('receivables.upcoming', [
            ...$data,
            'cuotas' => $cuotas,
            'filtros' => $request->only(['q', 'client', 'desde', 'hasta']),
            'clients' => Client::query()->orderBy('nombre')->get(['id', 'nombre']),
        ]);
    }

    public function upcomingPdf(Request $request): Response
    {
        $data = $this->upcomingData($request);

        $pdf = Pdf::loadView('pdf.receivable-upcoming', [
            ...$data,
            'filtros' => $request->only(['q', 'client', 'desde', 'hasta']),
        ])
            ->setPaper('letter', 'landscape')
            ->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->download('proximos-vencimientos-'.now()->format('Y-m-d').'.pdf');
    }

    public function create(): View
    {
        $frecuencia = PaymentFrequency::Mensual;

        return view('receivables.create', [
            'clients' => Client::query()->active()->orderBy('nombre')->get(),
            'frecuenciaDefault' => $frecuencia,
            'modalidadDefault' => ReceivableModality::Plan,
            'tipoPlanDefault' => ReceivablePlanType::Tasa12,
            'fechaDesembolso' => now()->toDateString(),
            'fechaPrimerPago' => now()->addMonthNoOverflow()->toDateString(),
            'fechaVencimiento' => now()->addMonthNoOverflow()->toDateString(),
            'tasaDefault' => (float) config('cuentas.tasa_interes_default', 8),
            'tasaMoraDefault' => (float) config('cuentas.tasa_mora_default', 5),
        ]);
    }

    public function store(StoreReceivableRequest $request, ReceivableService $service): RedirectResponse
    {
        $receivable = $service->create($request->validated(), $request->user());

        $mensaje = $receivable->isIrregular()
            ? 'Contrato '.$receivable->codigo.' creado. Registra los abonos cuando el cliente pague.'
            : 'Contrato '.$receivable->codigo.' creado y plan de pagos generado.';

        return redirect()
            ->route('receivables.show', $receivable)
            ->with('success', $mensaje);
    }

    public function show(Receivable $receivable, MoraService $mora): View
    {
        $receivable->load([
            'client',
            'creator',
            'installments',
            'payments' => fn ($query) => $query
                ->with('user')
                ->latest('fecha_pago')
                ->latest('id'),
        ]);

        $siguiente = $receivable->installments->first(fn ($installment) => ! $installment->esta_pagada);

        return view('receivables.show', [
            'receivable' => $receivable,
            'siguiente' => $siguiente,
            'metodosPago' => PaymentMethod::options(),
            'mora' => $mora->totales($receivable, today()),
        ]);
    }

    public function pdf(Receivable $receivable): Response
    {
        abort_if(
            $receivable->isIrregular(),
            404,
            'Las cuentas con pagos flexibles no generan un plan de pagos en PDF.'
        );

        $receivable->load(['client', 'creator', 'installments']);

        $pdf = Pdf::loadView('pdf.receivable', ['receivable' => $receivable])
            ->setPaper('letter')
            ->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->download('plan-pagos-'.$receivable->codigo.'.pdf');
    }

    public function estadoPdf(Receivable $receivable, MoraService $mora): Response
    {
        $receivable->load([
            'client',
            'creator',
            'installments',
            'payments' => fn ($query) => $query
                ->with('user')
                ->latest('fecha_pago')
                ->latest('id'),
        ]);

        $pdf = Pdf::loadView('pdf.estado-cobrar', [
            'receivable' => $receivable,
            'mora' => $mora->totales($receivable, today()),
        ])
            ->setPaper('letter', 'landscape')
            ->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->download('estado-cuenta-'.$receivable->codigo.'.pdf');
    }

    public function cancel(Request $request, Receivable $receivable, ReceivableService $service): RedirectResponse
    {
        $data = $request->validate([
            'motivo' => ['nullable', 'string', 'max:500'],
        ], [
            'motivo.max' => 'El motivo no puede superar los 500 caracteres.',
        ]);

        $service->cancel($receivable, $data['motivo'] ?? null);

        return redirect()
            ->route('receivables.show', $receivable)
            ->with('success', 'El contrato fue marcado como cancelado.');
    }

    public function exonerarMora(Request $request, Receivable $receivable, ReceivableService $service): RedirectResponse
    {
        $data = $request->validate([
            'motivo' => ['required', 'string', 'max:500'],
        ], [
            'motivo.required' => 'Indica el motivo de la exoneración.',
            'motivo.max' => 'El motivo no puede superar los 500 caracteres.',
        ]);

        $exonerada = $service->exonerarMora($receivable, $request->user(), $data['motivo']);

        return redirect()
            ->route('receivables.show', $receivable)
            ->with('success', 'Se exoneraron $'.number_format($exonerada, 2).' de mora. La cuenta queda cerrada.');
    }

    public function destroy(Receivable $receivable, ReceivableService $service): RedirectResponse
    {
        $service->delete($receivable);

        return redirect()
            ->route('receivables.index')
            ->with('success', 'Contrato eliminado definitivamente.');
    }

    /**
     * Cuotas pendientes con vencimiento desde hoy en contratos activos.
     *
     * @return array{cuotas: Collection<int, Installment>, totales: array<string, mixed>}
     */
    private function upcomingData(Request $request): array
    {
        $filtros = $request->only(['q', 'client', 'desde', 'hasta']);
        $hoy = today();

        $cuotas = Installment::query()
            ->pending()
            ->with(['receivable.client'])
            ->whereDate('fecha_vencimiento', '>=', $hoy->toDateString())
            ->when($filtros['desde'] ?? null, fn (Builder $query, $desde) => $query->whereDate('fecha_vencimiento', '>=', $desde))
            ->when($filtros['hasta'] ?? null, fn (Builder $query, $hasta) => $query->whereDate('fecha_vencimiento', '<=', $hasta))
            ->whereHas('receivable', function (Builder $query) use ($filtros) {
                $query->where('estado', ReceivableStatus::Activo->value)
                    ->search($filtros['q'] ?? null)
                    ->when($filtros['client'] ?? null, fn (Builder $q, $client) => $q->where('client_id', $client));
            })
            ->orderBy('fecha_vencimiento')
            ->orderBy('receivable_id')
            ->orderBy('numero')
            ->get();

        $cuotas->each(function (Installment $cuota) use ($hoy) {
            $cuota->setAttribute(
                'dias_para_vencer',
                $cuota->fecha_vencimiento->isToday()
                    ? 0
                    : (int) round($hoy->copy()->startOfDay()->diffInDays($cuota->fecha_vencimiento->copy()->startOfDay(), true))
            );
        });

        return [
            'cuotas' => $cuotas,
            'totales' => [
                'cantidad' => $cuotas->count(),
                'contratos' => $cuotas->pluck('receivable_id')->unique()->count(),
                'monto' => round($cuotas->sum(fn (Installment $cuota) => (float) $cuota->monto), 2),
                'pagado' => round($cuotas->sum(fn (Installment $cuota) => (float) $cuota->monto_pagado), 2),
                'saldo' => round($cuotas->sum(fn (Installment $cuota) => $cuota->saldo), 2),
                'proximos30' => $cuotas
                    ->filter(fn (Installment $cuota) => $cuota->fecha_vencimiento->lte($hoy->copy()->addDays(30)))
                    ->count(),
                'primera' => $cuotas->first()?->fecha_vencimiento,
            ],
        ];
    }

    private function filteredQuery(Request $request): Builder
    {
        $filtros = $request->only(['q', 'estado', 'frecuencia']);

        return Receivable::query()
            ->search($filtros['q'] ?? null)
            ->when($filtros['estado'] ?? null, fn (Builder $query, $estado) => $query->where('estado', $estado))
            ->when($filtros['frecuencia'] ?? null, fn (Builder $query, $frecuencia) => $query->where('frecuencia', $frecuencia));
    }
}
