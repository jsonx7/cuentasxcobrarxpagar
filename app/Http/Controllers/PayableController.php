<?php

namespace App\Http\Controllers;

use App\Enums\PayablePaymentType;
use App\Enums\PayableReminderFrequency;
use App\Enums\PayableStatus;
use App\Enums\PaymentMethod;
use App\Http\Requests\StorePayableRequest;
use App\Models\Payable;
use App\Models\PayablePayment;
use App\Models\Supplier;
use App\Services\PayableService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class PayableController extends Controller
{
    public function index(Request $request): View
    {
        $filtros = $request->only(['q', 'estado', 'proveedor', 'desde', 'hasta']);
        $base = $this->filteredQuery($request);

        $totales = (clone $base)
            ->selectRaw('COUNT(*) as cantidad, COALESCE(SUM(monto), 0) as monto')
            ->first();

        $pagado = (float) PayablePayment::query()
            ->whereIn('payable_id', (clone $base)->select('payables.id'))
            ->sum('monto');

        $payables = $base
            ->with('supplier')
            ->withSum('payments', 'monto')
            ->withCount(['payments as abonos_count' => fn ($query) => $query->where('es_prima', false)])
            ->latest('fecha_emision')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('payables.index', [
            'payables' => $payables,
            'filtros' => $filtros,
            'totales' => [
                'cantidad' => (int) ($totales->cantidad ?? 0),
                'monto' => (float) ($totales->monto ?? 0),
                'pagado' => $pagado,
                'saldo' => max((float) ($totales->monto ?? 0) - $pagado, 0),
            ],
            'estados' => PayableStatus::options(),
            'suppliers' => Supplier::query()->orderBy('nombre')->get(['id', 'nombre']),
        ]);
    }

    public function overdue(Request $request): View
    {
        $filtros = $request->only(['q', 'proveedor']);

        $obligaciones = Payable::query()
            ->active()
            ->with('supplier')
            ->withSum('payments', 'monto')
            ->withCount(['payments as abonos_count' => fn ($query) => $query->where('es_prima', false)])
            ->search($filtros['q'] ?? null)
            ->when($filtros['proveedor'] ?? null, fn (Builder $query, $proveedor) => $query->where('supplier_id', $proveedor))
            ->get()
            ->filter(fn (Payable $payable) => $payable->recordatorio_vencido)
            ->sortBy(fn (Payable $payable) => $payable->fecha_proxima_pago)
            ->values();

        $perPage = 15;
        $pagina = max((int) $request->integer('page', 1), 1);
        $payables = new LengthAwarePaginator(
            $obligaciones->forPage($pagina, $perPage)->values(),
            $obligaciones->count(),
            $perPage,
            $pagina,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return view('payables.overdue', [
            'payables' => $payables,
            'filtros' => $filtros,
            'totales' => [
                'cantidad' => $obligaciones->count(),
                'deuda' => round($obligaciones->sum(fn (Payable $payable) => (float) $payable->monto), 2),
                'saldo' => round($obligaciones->sum(fn (Payable $payable) => $payable->saldo_pendiente), 2),
                'dias' => (int) $obligaciones->max(fn (Payable $payable) => $payable->fecha_proxima_pago?->diffInDays(today()) ?? 0),
            ],
            'suppliers' => Supplier::query()->orderBy('nombre')->get(['id', 'nombre']),
        ]);
    }

    public function upcoming(Request $request): View
    {
        $data = $this->upcomingData($request);

        $perPage = 15;
        $pagina = max((int) $request->integer('page', 1), 1);
        $payables = new LengthAwarePaginator(
            $data['obligaciones']->forPage($pagina, $perPage)->values(),
            $data['obligaciones']->count(),
            $perPage,
            $pagina,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return view('payables.upcoming', [
            ...$data,
            'payables' => $payables,
            'filtros' => $request->only(['q', 'proveedor', 'desde', 'hasta']),
            'suppliers' => Supplier::query()->orderBy('nombre')->get(['id', 'nombre']),
        ]);
    }

    public function upcomingPdf(Request $request): Response
    {
        $data = $this->upcomingData($request);

        $pdf = Pdf::loadView('pdf.payable-upcoming', [
            ...$data,
            'filtros' => $request->only(['q', 'proveedor', 'desde', 'hasta']),
        ])
            ->setPaper('letter', 'landscape')
            ->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->download('proximos-pagos-'.now()->format('Y-m-d').'.pdf');
    }

    public function create(): View
    {
        return view('payables.create', [
            'suppliers' => Supplier::query()->active()->orderBy('nombre')->get(),
            'tiposPago' => PayablePaymentType::options(),
            'frecuencias' => PayableReminderFrequency::options(),
        ]);
    }

    public function store(StorePayableRequest $request, PayableService $service): RedirectResponse
    {
        $payable = $service->create($request->validated(), $request->user());

        return redirect()
            ->route('payables.show', $payable)
            ->with('success', 'Obligación '.$payable->codigo.' registrada correctamente.');
    }

    public function show(Payable $payable): View
    {
        $payable->load([
            'supplier',
            'creator',
            'payments' => fn ($query) => $query->with('user')->latest('fecha_pago')->latest('id'),
        ]);

        return view('payables.show', [
            'payable' => $payable,
            'metodosPago' => PaymentMethod::options(),
            'frecuencias' => PayableReminderFrequency::options(),
        ]);
    }

    public function registerBl(Request $request, Payable $payable, PayableService $service): RedirectResponse
    {
        $data = $request->validate([
            'fecha_bl' => ['required', 'date', 'before_or_equal:today'],
            'plazo_dias_bl' => ['required', 'integer', 'min:1', 'max:3650'],
        ], [
            'fecha_bl.required' => 'Indica la fecha del BL.',
            'fecha_bl.date' => 'La fecha del BL no es válida.',
            'fecha_bl.before_or_equal' => 'La fecha del BL no puede ser futura.',
            'plazo_dias_bl.required' => 'Indica el plazo en días desde el BL.',
            'plazo_dias_bl.integer' => 'El plazo desde el BL debe expresarse en días.',
            'plazo_dias_bl.min' => 'El plazo desde el BL debe ser de al menos un día.',
            'plazo_dias_bl.max' => 'El plazo desde el BL no puede superar los 3650 días.',
        ]);

        $service->registerBl($payable, $data);

        return redirect()
            ->route('payables.show', $payable)
            ->with('success', 'BL registrado. El vencimiento fue calculado con el plazo indicado.');
    }

    public function pdf(Payable $payable): Response
    {
        $payable->load([
            'supplier',
            'creator',
            'payments' => fn ($query) => $query->with('user')->latest('fecha_pago')->latest('id'),
        ]);

        $pdf = Pdf::loadView('pdf.payable', ['payable' => $payable])
            ->setPaper('letter', 'landscape')
            ->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->download('estado-cuenta-'.$payable->codigo.'.pdf');
    }

    public function cancel(Request $request, Payable $payable, PayableService $service): RedirectResponse
    {
        $data = $request->validate([
            'motivo' => ['nullable', 'string', 'max:500'],
        ], [
            'motivo.max' => 'El motivo no puede superar los 500 caracteres.',
        ]);

        $service->cancel($payable, $data['motivo'] ?? null);

        return redirect()
            ->route('payables.show', $payable)
            ->with('success', 'La obligación fue marcada como cancelada.');
    }

    public function destroy(Payable $payable, PayableService $service): RedirectResponse
    {
        $service->delete($payable);

        return redirect()
            ->route('payables.index')
            ->with('success', 'Obligación eliminada definitivamente.');
    }

    /**
     * Recordatorios futuros de obligaciones abiertas, ordenados por fecha.
     *
     * @return array{obligaciones: Collection<int, Payable>, totales: array<string, mixed>}
     */
    private function upcomingData(Request $request): array
    {
        $filtros = $request->only(['q', 'proveedor', 'desde', 'hasta']);

        $obligaciones = Payable::query()
            ->active()
            ->with('supplier')
            ->withSum('payments', 'monto')
            ->withCount(['payments as abonos_count' => fn ($query) => $query->where('es_prima', false)])
            ->search($filtros['q'] ?? null)
            ->when($filtros['proveedor'] ?? null, fn (Builder $query, $proveedor) => $query->where('supplier_id', $proveedor))
            ->get()
            ->filter(function (Payable $payable) use ($filtros) {
                $fecha = $payable->fecha_proxima_pago;

                if (! $fecha || $fecha->lt(today())) {
                    return false;
                }

                if (! empty($filtros['desde']) && $fecha->toDateString() < $filtros['desde']) {
                    return false;
                }

                if (! empty($filtros['hasta']) && $fecha->toDateString() > $filtros['hasta']) {
                    return false;
                }

                return true;
            })
            ->sortBy(fn (Payable $payable) => $payable->fecha_proxima_pago)
            ->values();

        return [
            'obligaciones' => $obligaciones,
            'totales' => [
                'cantidad' => $obligaciones->count(),
                'deuda' => round($obligaciones->sum(fn (Payable $payable) => (float) $payable->monto), 2),
                'pagado' => round($obligaciones->sum(fn (Payable $payable) => $payable->total_pagado), 2),
                'saldo' => round($obligaciones->sum(fn (Payable $payable) => $payable->saldo_pendiente), 2),
                'proximos30' => $obligaciones->filter(fn (Payable $payable) => $payable->fecha_proxima_pago->lte(today()->addDays(30)))->count(),
                'primera' => $obligaciones->first()?->fecha_proxima_pago,
            ],
        ];
    }

    private function filteredQuery(Request $request): Builder
    {
        $filtros = $request->only(['q', 'estado', 'proveedor', 'desde', 'hasta']);

        return Payable::query()
            ->search($filtros['q'] ?? null)
            ->when($filtros['estado'] ?? null, fn (Builder $query, $estado) => $query->where('estado', $estado))
            ->when($filtros['proveedor'] ?? null, fn (Builder $query, $proveedor) => $query->where('supplier_id', $proveedor))
            ->when($filtros['desde'] ?? null, fn (Builder $query, $desde) => $query->whereDate('fecha_vencimiento', '>=', $desde))
            ->when($filtros['hasta'] ?? null, fn (Builder $query, $hasta) => $query->whereDate('fecha_vencimiento', '<=', $hasta));
    }
}
