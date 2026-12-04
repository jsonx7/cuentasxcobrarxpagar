<?php

namespace App\Http\Controllers;

use App\Enums\PayablePaymentType;
use App\Enums\PayableReminderFrequency;
use App\Enums\PayableStatus;
use App\Enums\PaymentFrequency;
use App\Enums\PaymentMethod;
use App\Enums\ReceivableModality;
use App\Enums\ReceivableStatus;
use App\Models\Installment;
use App\Models\Payable;
use App\Models\PayablePayment;
use App\Models\Payment;
use App\Models\Receivable;
use App\Models\Supplier;
use App\Services\MoraService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function index(MoraService $mora): View
    {
        $activos = Receivable::query()->where('estado', ReceivableStatus::Activo->value);

        $vencidas = Installment::query()
            ->overdue()
            ->whereHas('receivable', fn ($query) => $query->where('estado', ReceivableStatus::Activo->value))
            ->get();

        $conMora = Installment::query()
            ->conMoraPendiente()
            ->whereHas('receivable', fn ($query) => $query->whereIn('estado', [
                ReceivableStatus::Activo->value,
                ReceivableStatus::Pagado->value,
            ]))
            ->get();

        return view('reports.index', [
            'contratosActivos' => (clone $activos)->count(),
            'cartera' => round((float) (clone $activos)->sum('total_a_pagar'), 2),
            'cuotasVencidas' => $vencidas->count(),
            'moraPendiente' => round($conMora->sum(fn (Installment $cuota) => $mora->pendiente($cuota, today())), 2),
            'cobradoMes' => round((float) Payment::query()
                ->whereBetween('fecha_pago', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
                ->sum('monto'), 2),
            'pagadoMes' => round((float) PayablePayment::query()
                ->whereBetween('fecha_pago', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
                ->sum('monto'), 2),
            'estados' => ReceivableStatus::options(),
            'frecuencias' => PaymentFrequency::options(),
            'metodos' => PaymentMethod::options(),
        ]);
    }

    public function receivables(Request $request): View
    {
        $data = $this->receivablesData($request);

        return view('reports.receivables', [
            ...$data,
            'filtros' => $request->only(['q', 'estado', 'frecuencia', 'modalidad', 'desde', 'hasta']),
            'estados' => ReceivableStatus::options(),
            'frecuencias' => PaymentFrequency::options(),
            'modalidades' => ReceivableModality::options(),
        ]);
    }

    public function receivablesPdf(Request $request): Response
    {
        $data = $this->receivablesData($request);

        $pdf = Pdf::loadView('pdf.receivables-consolidated', $data)
            ->setPaper('letter', 'landscape')
            ->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->download('consolidado-cuentas-por-cobrar-'.now()->format('Y-m-d').'.pdf');
    }

    public function payables(Request $request): View
    {
        $data = $this->payablesData($request);

        return view('reports.payables', [
            ...$data,
            'filtros' => $request->only(['q', 'estado', 'proveedor', 'tipo_pago', 'frecuencia_recordatorio', 'desde', 'hasta']),
            'estados' => PayableStatus::options(),
            'tiposPago' => PayablePaymentType::options(),
            'frecuencias' => PayableReminderFrequency::options(),
            'suppliers' => Supplier::query()->orderBy('nombre')->get(['id', 'nombre']),
        ]);
    }

    public function payablesPdf(Request $request): Response
    {
        $data = $this->payablesData($request);

        $pdf = Pdf::loadView('pdf.payables-consolidated', $data)
            ->setPaper('letter', 'landscape')
            ->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->download('consolidado-cuentas-por-pagar-'.now()->format('Y-m-d').'.pdf');
    }

    public function overdue(Request $request, MoraService $mora): View
    {
        $data = $this->overdueData($request, $mora);

        return view('reports.overdue', [
            ...$data,
            'filtros' => $request->only(['q']),
        ]);
    }

    public function overduePdf(Request $request, MoraService $mora): Response
    {
        $data = $this->overdueData($request, $mora);

        $pdf = Pdf::loadView('pdf.overdue', $data)
            ->setPaper('letter', 'landscape')
            ->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->download('cuotas-vencidas-'.now()->format('Y-m-d').'.pdf');
    }

    /**
     * @return array{receivables: Collection<int, Receivable>, totales: array<string, float|int>}
     */
    private function receivablesData(Request $request): array
    {
        $filtros = $request->only(['q', 'estado', 'frecuencia', 'modalidad', 'desde', 'hasta']);

        $receivables = Receivable::query()
            ->with('client')
            ->withSum('payments', 'monto')
            ->search($filtros['q'] ?? null)
            ->when($filtros['estado'] ?? null, fn (Builder $query, $estado) => $query->where('estado', $estado))
            ->when($filtros['frecuencia'] ?? null, fn (Builder $query, $frecuencia) => $query->where('frecuencia', $frecuencia))
            ->when($filtros['modalidad'] ?? null, fn (Builder $query, $modalidad) => $query->where('modalidad', $modalidad))
            ->when($filtros['desde'] ?? null, fn (Builder $query, $desde) => $query->whereDate('fecha_desembolso', '>=', $desde))
            ->when($filtros['hasta'] ?? null, fn (Builder $query, $hasta) => $query->whereDate('fecha_desembolso', '<=', $hasta))
            ->orderByDesc('fecha_desembolso')
            ->orderByDesc('id')
            ->get();

        $monto = $receivables->sum(fn (Receivable $receivable) => (float) $receivable->monto);
        $total = $receivables->sum(fn (Receivable $receivable) => (float) $receivable->total_a_pagar);
        $pagado = $receivables->sum(fn (Receivable $receivable) => $receivable->total_pagado);

        return [
            'receivables' => $receivables,
            'totales' => [
                'cantidad' => $receivables->count(),
                'monto' => round($monto, 2),
                'total' => round($total, 2),
                'pagado' => round($pagado, 2),
                'saldo' => round(max($total - $pagado, 0), 2),
            ],
        ];
    }

    /**
     * @return array{payables: Collection<int, Payable>, totales: array<string, float|int>}
     */
    private function payablesData(Request $request): array
    {
        $filtros = $request->only(['q', 'estado', 'proveedor', 'tipo_pago', 'frecuencia_recordatorio', 'desde', 'hasta']);

        $payables = Payable::query()
            ->with('supplier')
            ->withSum('payments', 'monto')
            ->withCount(['payments as abonos_count' => fn ($query) => $query->where('es_prima', false)])
            ->search($filtros['q'] ?? null)
            ->when($filtros['estado'] ?? null, fn (Builder $query, $estado) => $query->where('estado', $estado))
            ->when($filtros['proveedor'] ?? null, fn (Builder $query, $proveedor) => $query->where('supplier_id', $proveedor))
            ->when($filtros['tipo_pago'] ?? null, fn (Builder $query, $tipoPago) => $query->where('tipo_pago', $tipoPago))
            ->when($filtros['frecuencia_recordatorio'] ?? null, fn (Builder $query, $frecuencia) => $query->where('frecuencia_recordatorio', $frecuencia))
            ->when($filtros['desde'] ?? null, fn (Builder $query, $desde) => $query->whereDate('fecha_emision', '>=', $desde))
            ->when($filtros['hasta'] ?? null, fn (Builder $query, $hasta) => $query->whereDate('fecha_emision', '<=', $hasta))
            ->orderByDesc('fecha_emision')
            ->orderByDesc('id')
            ->get();

        $monto = $payables->sum(fn (Payable $payable) => (float) $payable->monto);
        $pagado = $payables->sum(fn (Payable $payable) => $payable->total_pagado);

        return [
            'payables' => $payables,
            'totales' => [
                'cantidad' => $payables->count(),
                'monto' => round($monto, 2),
                'pagado' => round($pagado, 2),
                'saldo' => round(max($monto - $pagado, 0), 2),
            ],
        ];
    }

    /**
     * @return array{installments: Collection<int, Installment>, totales: array<string, float|int>}
     */
    private function overdueData(Request $request, MoraService $mora): array
    {
        $filtros = $request->only(['q']);

        $installments = Installment::query()
            ->with(['receivable.client'])
            ->conMoraPendiente()
            ->whereHas('receivable', function (Builder $query) use ($filtros) {
                $query->where('estado', '!=', ReceivableStatus::Cancelado->value)
                    ->search($filtros['q'] ?? null);
            })
            ->orderBy('fecha_vencimiento')
            ->orderBy('receivable_id')
            ->orderBy('numero')
            ->get();

        $installments->each(function (Installment $installment) use ($mora) {
            $installment->setAttribute('mora_pendiente', $mora->pendiente($installment, today()));
        });

        $installments = $installments
            ->filter(fn (Installment $installment) => (float) $installment->mora_pendiente > 0.004)
            ->values();

        return [
            'installments' => $installments,
            'totales' => [
                'cantidad' => $installments->count(),
                'contratos' => $installments->pluck('receivable_id')->unique()->count(),
                'monto' => round($installments->sum(fn (Installment $installment) => $installment->saldo), 2),
                'mora' => round($installments->sum(fn (Installment $installment) => (float) $installment->mora_pendiente), 2),
            ],
        ];
    }
}
