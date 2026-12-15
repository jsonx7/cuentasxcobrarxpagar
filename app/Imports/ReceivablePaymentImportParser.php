<?php

namespace App\Imports;

use App\Enums\PaymentMethod;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Lee un Excel de abonos por cobrar generado por el sistema. Cada fila
 * identifica una cuota por su `cuota_id`; solo se procesan filas con monto.
 */
class ReceivablePaymentImportParser
{
    private const MAX_FILAS = 2000;

    /**
     * @return array{rows: array<int, array<string, mixed>>, errors: array<int, string>, warnings: array<int, string>, hoja: string, hojas: int}
     */
    public function parse(string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(false);
        $spreadsheet = $reader->load($path);

        $sheet = $spreadsheet->getSheet(0);
        $hoja = $sheet->getTitle();
        $hojas = $spreadsheet->getSheetCount();

        $errors = [];
        $warnings = [];
        $rows = [];

        if ($hojas > 1) {
            $warnings[] = 'El archivo tiene '.$hojas.' hojas; solo se importa la primera ("'.$hoja.'").';
        }

        $headerRow = $this->findHeaderRow($sheet);
        if ($headerRow === null) {
            return [
                'rows' => [],
                'errors' => ['No se encontró la tabla de abonos. Usa la plantilla exportada por el sistema.'],
                'warnings' => $warnings,
                'hoja' => $hoja,
                'hojas' => $hojas,
            ];
        }

        $map = $this->mapColumns($sheet, $headerRow);

        foreach (['cuota_id', 'fecha_pago', 'monto_abono', 'metodo'] as $required) {
            if (! isset($map[$required])) {
                $errors[] = 'La plantilla no tiene la columna requerida "'.$this->labelFor($required).'". Descarga nuevamente el listado.';
            }
        }

        if ($errors !== []) {
            return [
                'rows' => [],
                'errors' => array_values(array_unique($errors)),
                'warnings' => array_values(array_unique($warnings)),
                'hoja' => $hoja,
                'hojas' => $hojas,
            ];
        }

        $maxRow = $sheet->getHighestDataRow();
        $vacias = 0;
        $seen = [];

        for ($row = $headerRow + 1; $row <= $maxRow; $row++) {
            $cuotaIdRaw = $this->cellIn($sheet, $row, $map, 'cuota_id');
            $fechaPagoRaw = $this->cellIn($sheet, $row, $map, 'fecha_pago');
            $montoRaw = $this->cellIn($sheet, $row, $map, 'monto_abono');
            $metodoRaw = $this->cellIn($sheet, $row, $map, 'metodo');
            $referenciaRaw = $this->cellIn($sheet, $row, $map, 'referencia');
            $notasRaw = $this->cellIn($sheet, $row, $map, 'notas');

            $montoTexto = $this->text($montoRaw);
            $fechaTexto = $this->text($fechaPagoRaw);
            $cuotaTexto = $this->text($cuotaIdRaw);
            $metodoTexto = $this->text($metodoRaw);
            $referenciaTexto = $this->text($referenciaRaw);
            $notasTexto = $this->text($notasRaw);

            $vacia = $cuotaTexto === '' && $fechaTexto === '' && $montoTexto === '' && $metodoTexto === '' && $referenciaTexto === '' && $notasTexto === '';
            if ($vacia) {
                $vacias++;
                if ($vacias >= 3) {
                    break;
                }

                continue;
            }
            $vacias = 0;

            $monto = $this->toNumber($montoRaw);
            $tieneMonto = $monto !== null && abs($monto) > 0.00001;
            $tieneDatosPago = $fechaTexto !== '' || $metodoTexto !== '' || $referenciaTexto !== '' || $notasTexto !== '';

            // Filas sin monto son omitidas (listado descargado pero no cobrado).
            if (! $tieneMonto) {
                if ($tieneDatosPago && $cuotaTexto !== '') {
                    $warnings[] = 'Fila '.$row.': tiene datos de pago pero no monto; se omitió.';
                }

                continue;
            }

            $rowErrors = [];
            $cuotaId = $this->toInteger($cuotaIdRaw);
            if ($cuotaId === null || $cuotaId <= 0) {
                $rowErrors[] = 'La cuota_id no es válida.';
            } elseif (isset($seen[$cuotaId])) {
                $rowErrors[] = 'La cuota_id '.$cuotaId.' está repetida en el archivo (fila '.$seen[$cuotaId].').';
            } else {
                $seen[$cuotaId] = $row;
            }

            $fechaPago = $this->toDate($fechaPagoRaw);
            if ($fechaPago === null) {
                $rowErrors[] = 'La fecha de pago no es válida.';
            }

            if ($monto === null || $monto <= 0) {
                $rowErrors[] = 'El monto del abono debe ser mayor que cero.';
            } else {
                $monto = round($monto, 2);
            }

            $metodo = $this->normalizeMethod($metodoTexto);
            if ($metodo === null) {
                $validos = implode(', ', array_keys(PaymentMethod::options()));
                $rowErrors[] = 'El método "'.$metodoTexto.'" no es válido. Usa: '.$validos.'.';
            }

            $referencia = $referenciaTexto !== '' ? mb_substr($referenciaTexto, 0, 100) : null;
            $notas = $notasTexto !== '' ? mb_substr($notasTexto, 0, 1000) : null;

            $rows[] = [
                'fila' => $row,
                'cuota_id' => $cuotaId,
                'fecha_pago' => $fechaPago?->toDateString(),
                'fecha_pago_display' => $fechaPago?->format('d/m/Y'),
                'monto' => $monto,
                'metodo' => $metodo?->value,
                'metodo_label' => $metodo?->label(),
                'referencia' => $referencia,
                'notas' => $notas,
                'errors' => $rowErrors,
            ];

            if (count($rows) > self::MAX_FILAS) {
                $errors[] = 'El archivo supera el máximo de '.self::MAX_FILAS.' filas con abono.';
                break;
            }
        }

        if ($rows === []) {
            $errors[] = 'No se encontraron filas con monto a abonar. Llena la columna "Monto abono" en al menos una fila.';
        }

        return [
            'rows' => $rows,
            'errors' => array_values(array_unique($errors)),
            'warnings' => array_values(array_unique($warnings)),
            'hoja' => $hoja,
            'hojas' => $hojas,
        ];
    }

    private function findHeaderRow(Worksheet $sheet): ?int
    {
        $maxRow = min($sheet->getHighestDataRow(), 30);
        $maxCol = min(Coordinate::columnIndexFromString($sheet->getHighestDataColumn()), 30);

        for ($row = 1; $row <= $maxRow; $row++) {
            $foundCuota = false;
            $foundMonto = false;
            for ($col = 1; $col <= $maxCol; $col++) {
                $header = $this->normalize($this->text($this->value($sheet, $row, $col)));
                if ($header === '') {
                    continue;
                }
                if (str_contains($header, 'cuota') && str_contains($header, 'id')) {
                    $foundCuota = true;
                }
                if (str_contains($header, 'monto') && str_contains($header, 'abono')) {
                    $foundMonto = true;
                }
            }
            if ($foundCuota && $foundMonto) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @return array<string, int>
     */
    private function mapColumns(Worksheet $sheet, int $headerRow): array
    {
        $map = [];
        $maxCol = min(Coordinate::columnIndexFromString($sheet->getHighestDataColumn()), 40);

        for ($col = 1; $col <= $maxCol; $col++) {
            $header = $this->normalize($this->text($this->value($sheet, $headerRow, $col)));
            if ($header === '') {
                continue;
            }

            if (! isset($map['cuota_id']) && str_contains($header, 'cuota') && str_contains($header, 'id')) {
                $map['cuota_id'] = $col;

                continue;
            }
            if (! isset($map['fecha_pago']) && str_contains($header, 'fecha') && str_contains($header, 'pago')) {
                $map['fecha_pago'] = $col;

                continue;
            }
            if (! isset($map['monto_abono']) && str_contains($header, 'monto') && str_contains($header, 'abono')) {
                $map['monto_abono'] = $col;

                continue;
            }
            if (! isset($map['metodo']) && str_contains($header, 'metodo')) {
                $map['metodo'] = $col;

                continue;
            }
            if (! isset($map['referencia']) && str_contains($header, 'referencia')) {
                $map['referencia'] = $col;

                continue;
            }
            if (! isset($map['notas']) && str_contains($header, 'nota')) {
                $map['notas'] = $col;

                continue;
            }
        }

        return $map;
    }

    /**
     * @param  array<string, int>  $map
     */
    private function cellIn(Worksheet $sheet, int $row, array $map, string $key): mixed
    {
        if (! isset($map[$key])) {
            return null;
        }

        return $this->value($sheet, $row, $map[$key]);
    }

    private function value(Worksheet $sheet, int $row, int $col): mixed
    {
        $cell = $sheet->getCell([$col, $row]);
        $value = $cell->getValue();

        if ($value instanceof RichText) {
            $value = $value->getPlainText();
        }

        if (is_string($value) && str_starts_with($value, '=')) {
            try {
                return $cell->getCalculatedValue();
            } catch (\Throwable) {
                return null;
            }
        }

        return $value;
    }

    private function text(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_float($value)) {
            if (fmod($value, 1.0) === 0.0) {
                return (string) (int) $value;
            }

            return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
        }

        return trim((string) $value);
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = strtr($value, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        ]);

        return preg_replace('/\s+/', ' ', $value) ?? $value;
    }

    private function toNumber(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }

        $text = str_replace(['$', ' ', "\u{00A0}"], '', $text);

        // Acepta tanto "1234.56" como "1234,56" (decimal español) y separadores de miles.
        if (str_contains($text, ',') && ! str_contains($text, '.')) {
            $text = str_replace(',', '.', $text);
        } else {
            $text = str_replace(',', '', $text);
        }

        return is_numeric($text) ? (float) $text : null;
    }

    private function toInteger(mixed $value): ?int
    {
        $number = $this->toNumber($value);
        if ($number === null) {
            return null;
        }

        return (int) round($number);
    }

    private function toDate(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->startOfDay();
        }

        if (is_numeric($value)) {
            try {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->startOfDay();
            } catch (\Throwable) {
                return null;
            }
        }

        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'm/d/Y'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $text);
                if ($date !== false) {
                    return $date->startOfDay();
                }
            } catch (\Throwable) {
                // sigue probando
            }
        }

        try {
            return Carbon::parse($text)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    private function normalizeMethod(string $value): ?PaymentMethod
    {
        $normalized = $this->normalize($value);
        if ($normalized === '') {
            return null;
        }

        foreach (PaymentMethod::options() as $methodValue => $label) {
            if ($normalized === $this->normalize($methodValue) || $normalized === $this->normalize($label)) {
                return PaymentMethod::from($methodValue);
            }
        }

        // alias comunes
        return match ($normalized) {
            'deposito', 'depósito' => PaymentMethod::Deposito,
            'transferencia' => PaymentMethod::Transferencia,
            'efectivo' => PaymentMethod::Efectivo,
            'cheque' => null, // no existe en enum; se rechaza con mensaje claro
            default => null,
        };
    }

    private function labelFor(string $key): string
    {
        return match ($key) {
            'cuota_id' => 'Cuota ID',
            'fecha_pago' => 'Fecha pago',
            'monto_abono' => 'Monto abono',
            'metodo' => 'Metodo',
            default => $key,
        };
    }
}
