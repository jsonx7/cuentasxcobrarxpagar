<?php

namespace App\Imports;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Lee el plan de pagos de un cliente desde la primera hoja de un Excel con el
 * formato de `cuentaporpagarplan-template.xlsx`.
 *
 * Los metadatos se localizan por etiqueta (NOMBRE:, DUI:, TASA DE INTERÉS…)
 * y la tabla por sus encabezados, de modo que tolera filas o columnas movidas.
 * Las cuotas se importan tal como vienen: no se recalculan con PMT.
 */
class ReceivablePlanParser
{
    private const MAX_FILAS_METADATOS = 40;

    private const MAX_COLUMNAS = 16;

    private const MAX_CUOTAS = 520;

    /**
     * @return array<string, mixed>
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

        if ($hojas > 1) {
            $warnings[] = 'El archivo tiene '.$hojas.' hojas; solo se importa la primera ("'.$hoja.'").';
        }

        $meta = $this->readMetadata($sheet);

        $nombre = $this->cleanText($meta['nombre'] ?? null);
        $dui = $this->cleanText($meta['dui'] ?? null);
        $nit = $this->cleanText($meta['nit'] ?? null);
        $nrc = $this->cleanText($meta['nrc'] ?? null);
        $representante = $this->cleanText($meta['representante_legal'] ?? null);
        $concepto = $this->cleanText($meta['concepto'] ?? null);
        $fechaDesembolso = $this->toDate($meta['fecha_desembolso'] ?? null);

        $tasa = $this->toNumber($meta['tasa'] ?? null);
        if ($tasa !== null && $tasa > 0 && $tasa <= 1) {
            $tasa = round($tasa * 100, 2);
        }

        $monto = $this->toNumber($meta['monto'] ?? null);
        $plazoDeclarado = $this->toNumber($meta['plazo'] ?? null);

        $rows = [];
        $exactos = ['capital' => 0.0, 'interes' => 0.0, 'monto' => 0.0];
        $headerRow = $this->findHeaderRow($sheet);

        if ($headerRow === null) {
            $errors[] = 'No se encontró la tabla de cuotas. Agrega una fila de encabezados con "Fecha de pago" y "No. Cuota".';
        } else {
            $map = $this->mapColumns($sheet, $headerRow);

            if (! isset($map['fecha'])) {
                $errors[] = 'La tabla no tiene la columna de fechas de pago.';
            }

            if (! isset($map['monto'])) {
                $errors[] = 'La tabla no tiene la columna del valor de la cuota.';
            }

            if ($errors === []) {
                [$rows, $rowErrors, $rowWarnings, $exactos] = $this->readRows($sheet, $headerRow, $map);
                $errors = array_merge($errors, $rowErrors);
                $warnings = array_merge($warnings, $rowWarnings);
            }
        }

        if ($nombre === '') {
            array_unshift($errors, 'La hoja no contiene el nombre del cliente (etiqueta "NOMBRE:").');
        }

        if ($monto === null || $monto <= 0) {
            $errors[] = 'El monto del préstamo no es válido. Usa la etiqueta "Monto del préstamo".';
        }

        if ($tasa === null || $tasa < 0 || $tasa > 100) {
            $errors[] = 'La tasa de interés no es válida. Usa la etiqueta "Tasa de interés (año)".';
        }

        if ($rows === []) {
            $errors[] = 'No se encontraron cuotas para importar.';
        }

        if (count($rows) > self::MAX_CUOTAS) {
            $errors[] = 'No se pueden importar más de '.self::MAX_CUOTAS.' cuotas.';
        }

        $cuotas = count($rows);
        $totalCapital = $this->round(array_sum(array_column($rows, 'capital')));
        $totalCuotas = $this->round(array_sum(array_column($rows, 'monto')));
        $totalInteres = $this->round(array_sum(array_column($rows, 'interes')));
        $totalExtra = $this->round(array_sum(array_column($rows, 'abono_extra')));
        $pagadas = count(array_filter($rows, fn (array $row) => $row['pagada']));

        // El capital se valida con los valores exactos de las fórmulas. Sumar
        // cada cuota ya redondeada a centavos acumula diferencias de redondeo
        // (por ejemplo, $52,000.04 en un plan de 96 cuotas de $52,000.00).
        $capitalExacto = $this->round($exactos['capital']);
        $montoRedondeado = $monto !== null ? $this->round($monto) : null;

        // Regla del negocio: el capital del plan no puede superar el monto.
        if ($montoRedondeado !== null && $montoRedondeado > 0 && $capitalExacto > $montoRedondeado + 0.005) {
            $errors[] = 'El capital de las cuotas ($'.number_format($capitalExacto, 2).') supera el monto del préstamo ($'
                .number_format($montoRedondeado, 2).') por $'.number_format($capitalExacto - $montoRedondeado, 2)
                .'. Corrige el Excel: el capital abonado en total no puede ser mayor que el monto.';
        }

        if ($montoRedondeado !== null && $montoRedondeado > 0 && $capitalExacto < $montoRedondeado - 0.005) {
            $warnings[] = 'La suma del capital de las cuotas ($'.number_format($capitalExacto, 2)
                .') no coincide con el monto del préstamo ($'.number_format($montoRedondeado, 2)
                .'). Se importará tal como está.';
        }

        if ($montoRedondeado !== null && $montoRedondeado > 0
            && $capitalExacto <= $montoRedondeado + 0.005
            && abs($totalCapital - $capitalExacto) >= 0.005) {
            $warnings[] = 'La suma de las cuotas redondeadas a centavos ($'.number_format($totalCapital, 2)
                .') difiere del capital exacto del Excel ($'.number_format($capitalExacto, 2)
                .') por redondeo; el plan se importa tal como está.';
        }

        if ($plazoDeclarado !== null && (int) round($plazoDeclarado) !== $cuotas && $cuotas > 0) {
            $warnings[] = 'El plazo declarado ('.(int) round($plazoDeclarado).' meses) no coincide con las cuotas encontradas ('.$cuotas.').';
        }

        if ($rows !== [] && abs((float) end($rows)['saldo_pendiente']) > 0.005) {
            $warnings[] = 'La última cuota deja un capital pendiente de $'.number_format((float) end($rows)['saldo_pendiente'], 2)
                .'. Se importará tal como está.';
        }

        if ($totalExtra > 0) {
            $warnings[] = 'El plan incluye abonos extraordinarios por $'.number_format($totalExtra, 2)
                .'; se guardan solo como referencia y no alteran el saldo.';
        }

        $valores = array_unique(array_column($rows, 'monto'));
        if (count($valores) > 1) {
            $warnings[] = 'Las cuotas no tienen todas el mismo valor; se importan tal como están.';
        }

        $primera = $rows[0] ?? null;
        $ultima = $rows === [] ? null : $rows[count($rows) - 1];

        return [
            'hoja' => $hoja,
            'hojas' => $hojas,
            'nombre' => $nombre,
            'dui' => $dui !== '' ? $dui : null,
            'nit' => $nit !== '' ? $nit : null,
            'nrc' => $nrc !== '' ? $nrc : null,
            'representante_legal' => $representante !== '' ? $representante : null,
            'concepto' => $concepto !== '' ? $concepto : null,
            'tasa_interes_anual' => $tasa,
            'monto' => $monto,
            'plazo_declarado' => $plazoDeclarado !== null ? (int) round($plazoDeclarado) : null,
            'fecha_desembolso' => $fechaDesembolso?->toDateString(),
            'rows' => $rows,
            'totales' => [
                'cuotas' => $cuotas,
                'capital' => $totalCapital,
                'capital_exacto' => $capitalExacto,
                'monto' => $totalCuotas,
                'interes' => $totalInteres,
                'abono_extra' => $totalExtra,
                'pagadas' => $pagadas,
                'primera_fecha' => $primera['fecha_vencimiento'] ?? null,
                'ultima_fecha' => $ultima['fecha_vencimiento'] ?? null,
            ],
            'errors' => array_values(array_unique($errors)),
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function readMetadata(Worksheet $sheet): array
    {
        $labels = [
            'nombre' => ['NOMBRE:'],
            'dui' => ['DUI:'],
            'nit' => ['NIT:'],
            'nrc' => ['NRC:'],
            'representante_legal' => ['REPRESENTANTE LEGAL'],
            'concepto' => ['EN CONCEPTO DE'],
            'fecha_desembolso' => ['FECHA DE DESEMBOLSO'],
            'tasa' => ['TASA DE INTERES'],
            'plazo' => ['TIEMPO'],
            'monto' => ['MONTO DEL PRESTAMO'],
        ];

        $found = [];
        $maxRow = min($sheet->getHighestDataRow(), self::MAX_FILAS_METADATOS);

        for ($row = 1; $row <= $maxRow; $row++) {
            for ($col = 1; $col <= self::MAX_COLUMNAS; $col++) {
                $texto = $this->text($this->value($sheet, $row, $col));

                if ($texto === '') {
                    continue;
                }

                $normalizado = $this->normalize($texto);

                foreach ($labels as $key => $needles) {
                    if (array_key_exists($key, $found)) {
                        continue;
                    }

                    foreach ($needles as $needle) {
                        if (! str_contains($normalizado, $needle)) {
                            continue;
                        }

                        $found[$key] = $this->valueToTheRight($sheet, $row, $col);

                        continue 3;
                    }
                }
            }
        }

        return $found;
    }

    private function valueToTheRight(Worksheet $sheet, int $row, int $col): mixed
    {
        $texto = $this->text($this->value($sheet, $row, $col));
        $pos = mb_strpos($texto, ':');

        if ($pos !== false) {
            $despues = trim(mb_substr($texto, $pos + 1));

            if ($despues !== '') {
                return $despues;
            }
        }

        $ultima = min($col + 8, Coordinate::columnIndexFromString($sheet->getHighestDataColumn()));

        for ($c = $col + 1; $c <= $ultima; $c++) {
            $value = $this->value($sheet, $row, $c);

            if ($value === null) {
                continue;
            }

            if (is_string($value) && trim($value) === '') {
                continue;
            }

            return $value;
        }

        return null;
    }

    private function findHeaderRow(Worksheet $sheet): ?int
    {
        $maxRow = min($sheet->getHighestDataRow(), 80);

        for ($row = 1; $row <= $maxRow; $row++) {
            $hasFecha = false;
            $hasCuota = false;

            for ($col = 1; $col <= self::MAX_COLUMNAS; $col++) {
                $header = $this->normalize($this->text($this->value($sheet, $row, $col)));

                if (str_contains($header, 'FECHA')) {
                    $hasFecha = true;
                }

                if (str_contains($header, 'CUOTA')) {
                    $hasCuota = true;
                }
            }

            if ($hasFecha && $hasCuota) {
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
        $ultima = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

        for ($col = 1; $col <= $ultima; $col++) {
            $header = $this->normalize($this->text($this->value($sheet, $headerRow, $col)));

            if ($header === '') {
                continue;
            }

            if (! isset($map['fecha']) && str_contains($header, 'FECHA')) {
                $map['fecha'] = $col;

                continue;
            }

            if (! isset($map['numero']) && str_contains($header, 'NO') && str_contains($header, 'CUOTA')) {
                $map['numero'] = $col;

                continue;
            }

            if (! isset($map['monto']) && str_contains($header, 'VALOR')) {
                $map['monto'] = $col;

                continue;
            }

            if (! isset($map['interes']) && str_contains($header, 'INTERES')) {
                $map['interes'] = $col;

                continue;
            }

            if (! isset($map['saldo']) && str_contains($header, 'PENDIENTE')) {
                $map['saldo'] = $col;

                continue;
            }

            if (! isset($map['abono_extra']) && str_contains($header, 'ABONO') && str_contains($header, 'EXTRA')) {
                $map['abono_extra'] = $col;

                continue;
            }

            if (! isset($map['capital']) && str_contains($header, 'CAPITAL')) {
                $map['capital'] = $col;

                continue;
            }

            if (! isset($map['estatus']) && (str_contains($header, 'ESTATUS') || str_contains($header, 'ESTADO'))) {
                $map['estatus'] = $col;
            }
        }

        return $map;
    }

    /**
     * @param  array<string, int>  $map
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, string>, 2: array<int, string>, 3: array<string, float>}
     */
    private function readRows(Worksheet $sheet, int $headerRow, array $map): array
    {
        $rows = [];
        $errors = [];
        $warnings = [];
        $maxRow = $sheet->getHighestDataRow();
        $vacias = 0;
        $fechaAnterior = null;
        $numeros = [];
        $capitalExacto = 0.0;
        $interesExacto = 0.0;
        $montoExacto = 0.0;

        for ($row = $headerRow + 1; $row <= $maxRow; $row++) {
            $fechaRaw = $this->cellIn($sheet, $row, $map, 'fecha');
            $numeroRaw = $this->cellIn($sheet, $row, $map, 'numero');
            $montoRaw = $this->cellIn($sheet, $row, $map, 'monto');

            $vacia = $this->text($fechaRaw) === ''
                && $this->text($numeroRaw) === ''
                && $this->text($montoRaw) === '';

            if ($vacia) {
                $vacias++;

                if ($vacias >= 2) {
                    break;
                }

                continue;
            }

            $vacias = 0;

            $fecha = $this->toDate($fechaRaw);
            $numeroNumerico = $this->toNumber($numeroRaw);
            $montoNumerico = $this->toNumber($montoRaw);

            // Notas o filas de totales debajo de la tabla: sin fecha válida,
            // sin número y sin valor de cuota se consideran fin del plan.
            if ($fecha === null && $numeroNumerico === null && $montoNumerico === null) {
                break;
            }

            if ($fecha === null) {
                $errors[] = 'Fila '.$row.': la fecha de pago no es válida.';

                continue;
            }

            $monto = $montoNumerico;

            if ($monto === null || $monto <= 0) {
                $errors[] = 'Fila '.$row.': el valor de la cuota debe ser mayor que cero.';

                continue;
            }

            $interes = $this->toNumber($this->cellIn($sheet, $row, $map, 'interes')) ?? 0.0;
            $capital = $this->toNumber($this->cellIn($sheet, $row, $map, 'capital')) ?? round($monto - $interes, 2);
            $saldo = $this->toNumber($this->cellIn($sheet, $row, $map, 'saldo')) ?? 0.0;
            $extra = $this->toNumber($this->cellIn($sheet, $row, $map, 'abono_extra')) ?? 0.0;
            $estatusRaw = $this->text($this->cellIn($sheet, $row, $map, 'estatus'));
            $estatus = $this->normalize($estatusRaw);

            if ($interes < 0 || $capital < 0) {
                $errors[] = 'Fila '.$row.': el interés o el capital no pueden ser negativos.';
            }

            if ($fechaAnterior !== null && ! $fecha->gt($fechaAnterior)) {
                $errors[] = 'Fila '.$row.': la fecha de pago debe ser posterior a la fila anterior.';
            }

            $fechaAnterior = $fecha;

            $numeroRaw = $this->toNumber($numeroRaw);
            $numero = $numeroRaw !== null ? (int) round($numeroRaw) : count($rows) + 1;
            if (isset($numeros[$numero])) {
                $errors[] = 'Fila '.$row.': el número de cuota '.$numero.' está repetido.';
            }

            $numeros[$numero] = true;

            $pagada = str_contains($estatus, 'PAGAD');

            if (! $pagada && $estatus !== ''
                && ! str_contains($estatus, 'PENDIENTE')
                && ! str_contains($estatus, 'VENCID')
                && ! str_contains($estatus, 'ATRAS')) {
                $warnings[] = 'Fila '.$row.': estatus "'.$estatusRaw.'" desconocido; se importa como pendiente.';
            }

            if ($pagada && $fecha->isFuture()) {
                $warnings[] = 'Fila '.$row.': está marcada como PAGADO pero vence el '.$fecha->format('d/m/Y')
                    .'; se importa como pendiente.';
                $pagada = false;
            }

            $capitalExacto += $capital;
            $interesExacto += $interes;
            $montoExacto += $monto;

            $rows[] = [
                'numero' => $numero,
                'fila' => $row,
                'fecha_vencimiento' => $fecha->toDateString(),
                'monto' => $this->round($monto),
                'interes' => $this->round($interes),
                'capital' => $this->round($capital),
                'saldo_pendiente' => $this->round($saldo),
                'abono_extra' => $this->round($extra),
                'pagada' => $pagada,
            ];
        }

        return [$rows, $errors, $warnings, [
            'capital' => $capitalExacto,
            'interes' => $interesExacto,
            'monto' => $montoExacto,
        ]];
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

        return trim((string) $value);
    }

    private function cleanText(mixed $value): string
    {
        return trim((string) $this->text($value));
    }

    private function normalize(string $text): string
    {
        $text = Str::ascii($text);
        $text = mb_strtoupper($text);

        return trim(preg_replace('/\s+/', ' ', $text) ?? '');
    }

    private function toNumber(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $clean = str_replace([',', '$', ' ', "\u{00A0}"], '', trim((string) $value));

        return is_numeric($clean) ? (float) $clean : null;
    }

    private function toDate(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            $fecha = (float) $value;

            if ($fecha < 1 || $fecha > 2958465) {
                return null;
            }

            return Carbon::instance(ExcelDate::excelToDateTimeObject($fecha))->startOfDay();
        }

        $texto = trim((string) $value);

        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'd/m/y', 'd.m.Y'] as $formato) {
            try {
                $fecha = Carbon::createFromFormat($formato, $texto);
            } catch (\Throwable) {
                $fecha = null;
            }

            if ($fecha !== null && $fecha->format($formato) === $texto) {
                return $fecha->startOfDay();
            }
        }

        try {
            return Carbon::parse($texto)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    private function round(float $value): float
    {
        return round($value, 2);
    }
}
