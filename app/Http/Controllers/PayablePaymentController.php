<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Http\Requests\RegisterPayablePaymentRequest;
use App\Http\Requests\StorePayableInvoiceRequest;
use App\Models\Payable;
use App\Models\PayablePayment;
use App\Services\PayableInvoiceStorage;
use App\Services\PayableService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class PayablePaymentController extends Controller
{
    public function index(Request $request): View
    {
        $filtros = $request->only(['q', 'desde', 'hasta', 'metodo']);

        $query = PayablePayment::query()
            ->with(['payable.supplier', 'user'])
            ->betweenDates($filtros['desde'] ?? null, $filtros['hasta'] ?? null)
            ->when($filtros['metodo'] ?? null, fn (Builder $query, $metodo) => $query->where('metodo', $metodo))
            ->when($filtros['q'] ?? null, function (Builder $query, $term) {
                $term = trim($term);

                $query->where(function (Builder $query) use ($term) {
                    $query->where('referencia', 'like', "%{$term}%")
                        ->orWhere('notas', 'like', "%{$term}%")
                        ->orWhereHas('payable', function (Builder $query) use ($term) {
                            $query->where('codigo', 'like', "%{$term}%")
                                ->orWhere('concepto', 'like', "%{$term}%")
                                ->orWhereHas('supplier', function (Builder $query) use ($term) {
                                    $query->where('nombre', 'like', "%{$term}%")
                                        ->orWhere('nit', 'like', "%{$term}%");
                                });
                        });
                });
            });

        $totales = (clone $query)
            ->selectRaw('COUNT(*) as cantidad, COALESCE(SUM(monto), 0) as total')
            ->first();

        $payablePayments = $query
            ->orderByDesc('fecha_pago')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('payable-payments.index', [
            'payablePayments' => $payablePayments,
            'filtros' => $filtros,
            'metodos' => PaymentMethod::options(),
            'totales' => [
                'cantidad' => (int) ($totales->cantidad ?? 0),
                'total' => (float) ($totales->total ?? 0),
            ],
        ]);
    }

    public function store(
        RegisterPayablePaymentRequest $request,
        Payable $payable,
        PayableService $service,
        PayableInvoiceStorage $invoices,
    ): RedirectResponse {
        $data = $request->validated();
        $factura = $request->file('factura');
        unset($data['factura']);

        $payment = $service->registerPayment($payable, $data, $request->user());

        $redirect = redirect()
            ->route('payables.show', $payable)
            ->with('success', $factura ? 'Pago registrado y factura adjuntada correctamente.' : 'Pago registrado correctamente.');

        if ($factura) {
            try {
                $invoices->attach($payment, $factura);
            } catch (Throwable $e) {
                report($e);

                $redirect->with('warning', 'El pago se registró, pero la factura no se pudo guardar. Puedes adjuntarla desde el historial.');
            }
        }

        return $redirect;
    }

    public function showInvoice(PayablePayment $payablePayment, PayableInvoiceStorage $invoices): StreamedResponse|RedirectResponse
    {
        $response = $invoices->download($payablePayment);

        if (! $response) {
            return redirect()
                ->route('payables.show', $payablePayment->payable)
                ->with('error', 'La factura no está disponible.');
        }

        return $response;
    }

    public function storeInvoice(
        StorePayableInvoiceRequest $request,
        PayablePayment $payablePayment,
        PayableInvoiceStorage $invoices,
    ): RedirectResponse {
        $reemplazada = $payablePayment->tieneFactura();

        try {
            $invoices->attach($payablePayment, $request->file('factura'));
        } catch (Throwable $e) {
            report($e);

            return redirect()
                ->route('payables.show', $payablePayment->payable)
                ->with('error', 'No se pudo guardar la factura. Verifica el tamaño e intenta de nuevo.');
        }

        return redirect()
            ->route('payables.show', $payablePayment->payable)
            ->with('success', $reemplazada ? 'Factura reemplazada correctamente.' : 'Factura adjuntada correctamente.');
    }

    public function destroyInvoice(PayablePayment $payablePayment, PayableInvoiceStorage $invoices): RedirectResponse
    {
        $invoices->delete($payablePayment);

        return redirect()
            ->route('payables.show', $payablePayment->payable)
            ->with('success', 'Factura eliminada del pago.');
    }

    public function destroy(PayablePayment $payablePayment, PayableService $service, PayableInvoiceStorage $invoices): RedirectResponse
    {
        $payable = $payablePayment->payable;
        $invoices->delete($payablePayment);
        $service->deletePayment($payablePayment);

        return redirect()
            ->route('payables.show', $payable)
            ->with('success', 'Pago eliminado y obligación actualizada.');
    }
}
