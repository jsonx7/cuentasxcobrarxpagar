<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Enums\ReceivableModality;
use App\Enums\ReceivableStatus;
use App\Http\Requests\ConfirmPaymentImportRequest;
use App\Http\Requests\PreviewPaymentImportRequest;
use App\Imports\ReceivablePaymentImportParser;
use App\Models\Installment;
use App\Services\ReceivablePaymentImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentImportController extends Controller
{
    public function create(Request $request): View
    {
        $defaults = [
            'desde' => $request->query('desde', now()->startOfMonth()->toDateString()),
            'hasta' => $request->query('hasta', now()->endOfMonth()->toDateString()),
            'q' => $request->query('q', ''),
        ];

        $filters = $this->validatedFilters([
            'desde' => $defaults['desde'] === '' ? null : $defaults['desde'],
            'hasta' => $defaults['hasta'] === '' ? null : $defaults['hasta'],
            'q' => $defaults['q'] === '' ? null : $defaults['q'],
        ]);

        $previewRows = $this->exportRows($filters['desde'], $filters['hasta'], $filters['q']);

        return view('payments.import', [
            'defaults' => $defaults,
            'metodos' => PaymentMethod::options(),
            'previewRows' => $previewRows,
            'previewTotal' => round(array_sum(array_column($previewRows, 'saldo_cuota')), 2),
        ]);
    }

    public function template(Request $request): StreamedResponse
    {
        $filters = $this->validatedFilters($request->only(['desde', 'hasta', 'q']));
        $desde = $filters['desde'];
        $hasta = $filters['hasta'];
        $q = $filters['q'];

        $rows = $this->exportRows($desde, $hasta, $q);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Abonos por cobrar');

        $headers = [
            'A1' => 'Cuota ID',
            'B1' => 'Contrato',
            'C1' => 'Cliente',
            'D1' => 'Documento',
            'E1' => 'No. cuota',
            'F1' => 'Fecha vencimiento',
            'G1' => 'Saldo pendiente',
            'H1' => 'Fecha pago',
            'I1' => 'Monto abono',
            'J1' => 'Metodo',
            'K1' => 'Referencia',
            'L1' => 'Notas',
        ];

        foreach ($headers as $cell => $label) {
            $sheet->setCellValue($cell, $label);
        }

        $sheet->getStyle('A1:L1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $sheet->getStyle('A1:L1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1E293B');
        $sheet->getStyle('A1:L1')->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->freezePane('A2');

        $rowNum = 2;
        foreach ($rows as $row) {
            $sheet->setCellValue('A'.$rowNum, $row['cuota_id']);
            $sheet->setCellValue('B'.$rowNum, $row['contrato_codigo']);
            $sheet->setCellValue('C'.$rowNum, $row['cliente']);
            $sheet->setCellValue('D'.$rowNum, $row['documento']);
            $sheet->setCellValue('E'.$rowNum, $row['cuota_numero']);
            $sheet->setCellValue('F'.$rowNum, $row['fecha_vencimiento']);
            $sheet->setCellValue('G'.$rowNum, $row['saldo_cuota']);
            $sheet->setCellValue('H'.$rowNum, now()->toDateString());
            $sheet->setCellValue('I'.$rowNum, null);
            $sheet->setCellValue('J'.$rowNum, PaymentMethod::Efectivo->value);
            $sheet->setCellValue('K'.$rowNum, null);
            $sheet->setCellValue('L'.$rowNum, null);
            $rowNum++;
        }

        $last = max($rowNum - 1, 2);
        $sheet->getStyle('F2:F'.$last)->getNumberFormat()->setFormatCode('yyyy-mm-dd');
        $sheet->getStyle('H2:H'.$last)->getNumberFormat()->setFormatCode('yyyy-mm-dd');
        $sheet->getStyle('G2:G'.$last)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_NUMBER_00);
        $sheet->getStyle('I2:I'.$last)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_NUMBER_00);

        $methodList = '"'.implode(',', array_keys(PaymentMethod::options())).'"';
        for ($r = 2; $r <= max($last, 200); $r++) {
            $validation = $sheet->getCell('J'.$r)->getDataValidation();
            $validation->setType(DataValidation::TYPE_LIST);
            $validation->setErrorStyle(DataValidation::STYLE_STOP);
            $validation->setAllowBlank(true);
            $validation->setShowInputMessage(true);
            $validation->setShowErrorMessage(true);
            $validation->setShowDropDown(true);
            $validation->setFormula1($methodList);
            $validation->setErrorTitle('Método inválido');
            $validation->setError('Selecciona un método válido.');
            $validation->setPromptTitle('Método de pago');
            $validation->setPrompt('Valores permitidos: '.implode(', ', array_keys(PaymentMethod::options())));
        }

        $sheet->getStyle('H2:L'.max($last, 200))->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFFBEB');

        foreach (['A' => 10, 'B' => 16, 'C' => 34, 'D' => 18, 'E' => 10, 'F' => 16, 'G' => 14, 'H' => 14, 'I' => 14, 'J' => 16, 'K' => 20, 'L' => 36] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        $help = $spreadsheet->createSheet();
        $help->setTitle('Instrucciones');
        $help->setCellValue('A1', 'Cómo usar este archivo');
        $help->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $lines = [
            '1. Este listado incluye solo cuotas pendientes/vencidas de contratos activos (no Pagos Flexibles) dentro del rango de vencimiento seleccionado.',
            '2. Llena únicamente las filas que vas a cobrar: "Fecha pago", "Monto abono", "Metodo" (efectivo, transferencia, deposito, otro), "Referencia" y "Notas".',
            '3. No modifiques "Cuota ID" ni las columnas de identificación; se usan para aplicar el abono a la cuota correcta.',
            '4. La columna "Saldo pendiente" muestra lo que falta por pagar en cada cuota. El abono puede ser mayor: el excedente se aplica a las siguientes cuotas pendientes del mismo contrato, pero no puede superar el saldo pendiente total del contrato. Este archivo no registra mora.',
            '5. Deja en blanco "Monto abono" en las filas que no se cobrarán.',
            '6. Sube el archivo en Abonos > Importar abonos > Vista previa y confirma.',
        ];
        $r = 3;
        foreach ($lines as $line) {
            $help->setCellValue('A'.$r, $line);
            $r++;
        }
        $help->getColumnDimension('A')->setWidth(120);
        $help->getStyle('A3:A'.$r)->getAlignment()->setWrapText(true);

        $spreadsheet->setActiveSheetIndex(0);

        $filename = 'abonos-por-cobrar-'.now()->format('Ymd-His').'.xlsx';

        return response()->streamDownload(function () use ($spreadsheet): void {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function preview(
        PreviewPaymentImportRequest $request,
        ReceivablePaymentImportParser $parser,
        ReceivablePaymentImportService $service,
    ): View|RedirectResponse {
        $archivo = $request->file('archivo');

        try {
            $parsed = $parser->parse($archivo->getRealPath());
        } catch (\Throwable $e) {
            report($e);

            return back()
                ->withInput()
                ->withErrors(['archivo' => 'No se pudo leer el Excel. Verifica que no esté dañado y que sea la plantilla exportada por el sistema.']);
        }

        $plan = $service->prepare($parsed, $archivo->getClientOriginalName());

        $request->session()->put($this->sessionKey($plan['token']), $plan);

        return view('payments.import-preview', ['plan' => $plan]);
    }

    public function store(
        ConfirmPaymentImportRequest $request,
        ReceivablePaymentImportService $service,
    ): RedirectResponse {
        $token = (string) $request->validated('token');
        $plan = $request->session()->get($this->sessionKey($token));

        if (! is_array($plan)) {
            return redirect()
                ->route('payments.import.create')
                ->withErrors(['archivo' => 'La vista previa expiró o ya fue utilizada. Vuelve a subir el archivo.']);
        }

        $maxAgeSeconds = 30 * 60;
        $createdAt = isset($plan['created_at']) ? Carbon::parse($plan['created_at']) : null;
        if (! $createdAt || $createdAt->diffInSeconds(now()) > $maxAgeSeconds) {
            $request->session()->forget($this->sessionKey($token));

            return redirect()
                ->route('payments.import.create')
                ->withErrors(['archivo' => 'La vista previa expiró. Vuelve a subir el archivo.']);
        }

        try {
            $result = $service->import($plan, $request->user());
        } catch (ValidationException $e) {
            return redirect()
                ->route('payments.import.create')
                ->withErrors($e->errors());
        } catch (\Throwable $e) {
            report($e);

            return redirect()
                ->route('payments.import.create')
                ->withErrors(['archivo' => 'Ocurrió un error al importar los abonos. No se pudo completar la operación.']);
        }

        $request->session()->forget($this->sessionKey($token));

        $importados = (int) $result['importados'];
        $fallidos = $result['fallidos'];

        $mensaje = $importados === 1
            ? 'Se importó 1 abono correctamente.'
            : 'Se importaron '.$importados.' abonos correctamente.';

        $redirect = redirect()->route('payments.index')->with('success', $mensaje);

        if ($fallidos !== []) {
            $redirect->with('warning', count($fallidos).' fila(s) no se pudieron importar.')
                ->with('import_failures', $fallidos);
        }

        if ($importados === 0 && $fallidos !== []) {
            $redirect = redirect()->route('payments.import.create')
                ->withErrors(['archivo' => 'No se importó ningún abono. Revisa los errores reportados.'])
                ->with('import_failures', $fallidos);
        }

        return $redirect;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{desde: string|null, hasta: string|null, q: string|null}
     */
    private function validatedFilters(array $input): array
    {
        $validated = validator($input, [
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'q' => ['nullable', 'string', 'max:100'],
        ], [
            'desde.date' => 'La fecha inicial no es válida.',
            'hasta.date' => 'La fecha final no es válida.',
            'hasta.after_or_equal' => 'La fecha final debe ser igual o posterior a la inicial.',
            'q.max' => 'La búsqueda no puede exceder 100 caracteres.',
        ])->validate();

        $q = trim((string) ($validated['q'] ?? ''));

        return [
            'desde' => isset($validated['desde']) ? Carbon::parse($validated['desde'])->toDateString() : null,
            'hasta' => isset($validated['hasta']) ? Carbon::parse($validated['hasta'])->toDateString() : null,
            'q' => $q !== '' ? $q : null,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function exportRows(?string $desde, ?string $hasta, ?string $search = null): array
    {
        $query = Installment::query()
            ->with(['receivable.client'])
            ->whereHas('receivable', function ($q) use ($search) {
                $q->where('estado', '!=', ReceivableStatus::Cancelado->value)
                    ->where('modalidad', '!=', ReceivableModality::Irregular->value)
                    ->when($search, fn ($receivableQuery) => $receivableQuery->where(function ($match) use ($search) {
                        $match->whereHas('client', fn ($clientQuery) => $clientQuery->search($search))
                            ->orWhere('codigo', 'like', "%{$search}%");
                    }));
            })
            ->whereRaw('(monto - monto_pagado) > 0.009')
            ->orderBy('fecha_vencimiento')
            ->orderBy('id');

        if ($desde) {
            $query->whereDate('fecha_vencimiento', '>=', $desde);
        }
        if ($hasta) {
            $query->whereDate('fecha_vencimiento', '<=', $hasta);
        }

        return $query->get()->map(function (Installment $installment) {
            $receivable = $installment->receivable;
            $client = $receivable?->client;
            $saldoCuota = max((float) $installment->monto - (float) $installment->monto_pagado, 0);

            return [
                'cuota_id' => $installment->id,
                'contrato_codigo' => $receivable?->codigo,
                'cliente' => $client?->nombre,
                'documento' => $client?->documento,
                'cuota_numero' => $installment->numero,
                'fecha_vencimiento' => $installment->fecha_vencimiento?->toDateString(),
                'fecha_vencimiento_display' => $installment->fecha_vencimiento?->format('d/m/Y'),
                'saldo_cuota' => round($saldoCuota, 2),
            ];
        })->all();
    }

    private function sessionKey(string $token): string
    {
        return 'payments.import.'.$token;
    }
}
