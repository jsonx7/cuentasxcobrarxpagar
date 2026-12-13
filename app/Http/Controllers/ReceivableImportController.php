<?php

namespace App\Http\Controllers;

use App\Enums\ClientType;
use App\Http\Requests\ConfirmReceivableImportRequest;
use App\Http\Requests\PreviewReceivableImportRequest;
use App\Imports\ReceivablePlanParser;
use App\Services\ReceivableImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReceivableImportController extends Controller
{
    public function create(): View
    {
        return view('receivables.import');
    }

    public function preview(
        PreviewReceivableImportRequest $request,
        ReceivablePlanParser $parser,
        ReceivableImportService $service,
    ): View|RedirectResponse {
        $archivo = $request->file('archivo');

        try {
            $parsed = $parser->parse($archivo->getRealPath());
        } catch (\Throwable $e) {
            report($e);

            return redirect()
                ->route('receivables.import.create')
                ->withInput()
                ->withErrors(['archivo' => 'No se pudo leer el archivo. Verifica que sea un Excel válido (máximo 5 MB).']);
        }

        $plan = $service->prepare(
            $parsed,
            ClientType::from((string) $request->validated('tipo')),
            $archivo->getClientOriginalName(),
        );

        $request->session()->put('receivables.import', $plan);

        return view('receivables.import-preview', ['plan' => $plan]);
    }

    public function store(
        ConfirmReceivableImportRequest $request,
        ReceivableImportService $service,
    ): View|RedirectResponse {
        $plan = $request->session()->get('receivables.import');
        $token = (string) $request->validated('token');

        if (! is_array($plan) || ! hash_equals((string) ($plan['token'] ?? ''), $token)) {
            return redirect()
                ->route('receivables.import.create')
                ->with('error', 'La vista previa expiró. Vuelve a subir el archivo Excel.');
        }

        if (Carbon::parse($plan['created_at'])->addMinutes(30)->isPast()) {
            $request->session()->forget('receivables.import');

            return redirect()
                ->route('receivables.import.create')
                ->with('error', 'La vista previa expiró (30 minutos). Vuelve a subir el archivo Excel.');
        }

        if (! ($plan['puede_importar'] ?? false)) {
            return redirect()
                ->route('receivables.import.create')
                ->with('error', 'El archivo tiene errores o el contrato ya existe. Corrige el Excel y vuelve a subirlo.');
        }

        $fechaDesembolso = trim((string) $request->input('fecha_desembolso'));
        $primeraFecha = (string) ($plan['totales']['primera_fecha'] ?? '');

        $validator = Validator::make(
            ['fecha_desembolso' => $fechaDesembolso],
            [
                'fecha_desembolso' => array_values(array_filter([
                    'required',
                    'date',
                    $primeraFecha !== '' ? 'before_or_equal:'.$primeraFecha : null,
                ])),
            ],
            [
                'fecha_desembolso.required' => 'Indica la fecha de desembolso.',
                'fecha_desembolso.date' => 'La fecha de desembolso no es válida.',
                'fecha_desembolso.before_or_equal' => 'La fecha de desembolso no puede ser posterior a la primera fecha de pago'
                    .($primeraFecha !== '' ? ' ('.Carbon::parse($primeraFecha)->format('d/m/Y').')' : '').'.',
            ],
            ['fecha_desembolso' => 'fecha de desembolso'],
        );

        if ($validator->fails()) {
            $plan['contrato']['fecha_desembolso'] = $fechaDesembolso;
            $request->session()->put('receivables.import', $plan);

            return view('receivables.import-preview', ['plan' => $plan])
                ->withErrors($validator);
        }

        $plan['contrato']['fecha_desembolso'] = Carbon::parse($fechaDesembolso)->toDateString();
        $request->session()->put('receivables.import', $plan);

        try {
            $receivable = $service->import($plan, $request->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        $request->session()->forget('receivables.import');

        $pagadas = (int) ($plan['totales']['pagadas'] ?? 0);

        return redirect()
            ->route('receivables.show', $receivable)
            ->with('success', 'Contrato '.$receivable->codigo.' importado con '.count($plan['rows']).' cuota(s)'
                .($pagadas > 0 ? ' y '.$pagadas.' abono(s) histórico(s)' : '').'.');
    }

    public function template(): StreamedResponse
    {
        $spreadsheet = $this->templateSpreadsheet();

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, 'plantilla-plan-pagos-clientes.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function templateSpreadsheet(): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Plan de pagos');

        $sheet->setCellValue('B2', 'PLAN DE PAGO');
        $sheet->getStyle('B2')->getFont()->setBold(true)->setSize(16);

        $etiquetas = [
            ['B3', 'NOMBRE:'],
            ['B4', 'DUI:'],
            ['B5', 'EN CONCEPTO DE:'],
            ['B6', 'NIT:'],
            ['B7', 'NRC:'],
            ['B8', 'REPRESENTANTE LEGAL:'],
            ['B9', 'FECHA DE DESEMBOLSO:'],
        ];

        foreach ($etiquetas as [$celda, $texto]) {
            $sheet->setCellValue($celda, $texto);
            $sheet->getStyle($celda)->getFont()->setBold(true);
        }

        $sheet->setCellValue('B11', 'Tasa de interés (año)');
        $sheet->setCellValue('E11', 0.08);
        $sheet->setCellValue('B12', 'Tiempo (meses)');
        $sheet->setCellValue('E12', 12);
        $sheet->setCellValue('B13', 'Monto del préstamo');
        $sheet->setCellValue('E13', 1000);

        $headers = ['B' => 'Fecha de pago', 'C' => 'No. Cuota', 'D' => 'Valor de cuota', 'E' => 'Interés pagado',
            'F' => 'Capital abonado', 'G' => 'Capital pendiente', 'H' => 'Abono Extraord.', 'I' => 'Estatus'];

        foreach ($headers as $columna => $titulo) {
            $sheet->setCellValue($columna.'15', $titulo);
            $sheet->getStyle($columna.'15')->getFont()->setBold(true);
        }

        $monto = 1000.0;
        $tasa = 0.08;
        $plazo = 12;
        $periodica = $tasa / 12;
        $cuota = round($monto * $periodica / (1 - (1 + $periodica) ** (-$plazo)), 2);
        $saldo = $monto;
        $fecha = Carbon::create(2026, 1, 15)->startOfDay();

        for ($i = 1; $i <= $plazo; $i++) {
            $fila = 15 + $i;
            $interes = round($saldo * $periodica, 2);

            if ($i === $plazo) {
                $capital = round($saldo, 2);
                $valor = round($capital + $interes, 2);
            } else {
                $capital = round($cuota - $interes, 2);
                $valor = $cuota;
            }

            $saldo = round($saldo - $capital, 2);

            $sheet->setCellValue('B'.$fila, ExcelDate::PHPToExcel($fecha->copy()->addMonthsNoOverflow($i - 1)));
            $sheet->getStyle('B'.$fila)->getNumberFormat()->setFormatCode('dd/mm/yyyy');

            $sheet->setCellValue('C'.$fila, $i);
            $sheet->setCellValue('D'.$fila, $valor);
            $sheet->setCellValue('E'.$fila, $interes);
            $sheet->setCellValue('F'.$fila, $capital);
            $sheet->setCellValue('G'.$fila, $saldo);
            $sheet->setCellValue('H'.$fila, 0);
            $sheet->setCellValue('I'.$fila, $i <= 2 ? 'PAGADO' : '');

            foreach (['D', 'E', 'F', 'G', 'H'] as $columna) {
                $sheet->getStyle($columna.$fila)->getNumberFormat()->setFormatCode('#,##0.00');
            }
        }

        $sheet->setCellValue('B10', 'El capital total de las cuotas no puede superar el monto financiado.');
        $sheet->mergeCells('B10:I10');
        $sheet->setCellValue('B14', 'Marca PAGADO solo las cuotas ya cobradas; se importan como abonos históricos.');
        $sheet->mergeCells('B14:I14');

        $sheet->getStyle('B10')->getFont()->setItalic(true)->getColor()->setARGB('FF64748B');
        $sheet->getStyle('B14')->getFont()->setItalic(true)->getColor()->setARGB('FF64748B');

        $sheet->getColumnDimension('A')->setWidth(3);
        $sheet->getColumnDimension('B')->setWidth(24);
        $sheet->getColumnDimension('C')->setWidth(10);

        foreach (['D', 'E', 'F', 'G', 'H'] as $columna) {
            $sheet->getColumnDimension($columna)->setWidth(16);
        }

        $sheet->getColumnDimension('I')->setWidth(12);
        $sheet->freezePane('A16');

        return $spreadsheet;
    }
}
