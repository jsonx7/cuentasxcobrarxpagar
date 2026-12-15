<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Models\Installment;
use App\Models\Receivable;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReceivablePaymentImportService
{
    public function __construct(private readonly ReceivableService $receivables) {}

    /**
     * @param  array{rows: array<int, array<string, mixed>>, errors: array<int, string>, warnings: array<int, string>, hoja: string, hojas: int}  $parsed
     * @return array<string, mixed>
     */
    public function prepare(array $parsed, string $archivo): array
    {
        $rows = $parsed['rows'];
        $errors = $parsed['errors'];
        $warnings = $parsed['warnings'];

        $cuotaIds = collect($rows)->pluck('cuota_id')->filter()->unique()->values();
        $installments = Installment::query()
            ->with(['receivable.client'])
            ->whereIn('id', $cuotaIds)
            ->get()
            ->keyBy('id');

        $previewRows = [];
        $validCount = 0;
        $invalidCount = 0;
        $totalMonto = 0.0;
        /** @var array<int, float> $saldoDisponiblePorContrato */
        $saldoDisponiblePorContrato = [];

        foreach ($rows as $row) {
            $rowErrors = $row['errors'] ?? [];
            $cuotaId = $row['cuota_id'];
            /** @var Installment|null $installment */
            $installment = $cuotaId ? $installments->get($cuotaId) : null;
            $receivable = $installment?->receivable;

            $context = $this->contextFor($installment);

            if ($installment === null) {
                $rowErrors[] = 'La cuota no existe.';
            } else {
                $receivableErrors = $this->validateReceivable($receivable);
                $rowErrors = array_merge($rowErrors, $receivableErrors);

                if ($receivable && ! $receivable->isIrregular() && ! $receivable->isCancelado()) {
                    // validar saldo actual
                    $saldoCuota = max((float) $installment->monto - (float) $installment->monto_pagado, 0);
                    $saldoContrato = max((float) $receivable->saldo_pendiente, 0);
                    if ($saldoCuota <= 0.009) {
                        $rowErrors[] = 'La cuota ya está pagada.';
                    } elseif (isset($row['monto']) && (float) $row['monto'] > $saldoContrato + 0.009) {
                        $rowErrors[] = 'El monto ($'.number_format((float) $row['monto'], 2).') supera el saldo pendiente del contrato ($'.number_format($saldoContrato, 2).').';
                    }

                    if (empty($row['fecha_pago'])) {
                        // ya marcado por parser
                    }
                }
            }

            if ($rowErrors === [] && $receivable && ! $receivable->isIrregular() && ! $receivable->isCancelado()
                && isset($row['monto']) && (float) $row['monto'] > 0) {
                $contratoId = $receivable->id;
                $disponible = $saldoDisponiblePorContrato[$contratoId]
                    ?? max((float) $receivable->saldo_pendiente, 0);
                $monto = round((float) $row['monto'], 2);

                if ($monto > $disponible + 0.009) {
                    $rowErrors[] = 'El monto ($'.number_format($monto, 2).') supera el saldo pendiente disponible del contrato ($'.number_format($disponible, 2).').';
                } else {
                    $saldoDisponiblePorContrato[$contratoId] = round(max($disponible - $monto, 0), 2);
                }
            }

            $rowErrors = array_values(array_unique($rowErrors));
            $isValid = $rowErrors === [];
            if ($isValid) {
                $validCount++;
                $totalMonto += (float) ($row['monto'] ?? 0);
            } else {
                $invalidCount++;
            }

            $previewRows[] = array_merge($context, [
                'fila' => $row['fila'],
                'cuota_id' => $cuotaId,
                'fecha_pago' => $row['fecha_pago'],
                'fecha_pago_display' => $row['fecha_pago_display'],
                'monto' => $row['monto'],
                'metodo' => $row['metodo'],
                'metodo_label' => $row['metodo_label'],
                'referencia' => $row['referencia'],
                'notas' => $row['notas'],
                'errors' => $rowErrors,
                'valida' => $isValid,
            ]);
        }

        return [
            'token' => bin2hex(random_bytes(20)),
            'created_at' => now()->toIso8601String(),
            'archivo' => $archivo,
            'hoja' => $parsed['hoja'],
            'hojas' => $parsed['hojas'],
            'rows' => $previewRows,
            'errors' => array_values(array_unique($errors)),
            'warnings' => array_values(array_unique($warnings)),
            'totales' => [
                'filas' => count($previewRows),
                'validas' => $validCount,
                'invalidas' => $invalidCount,
                'monto' => round($totalMonto, 2),
            ],
            'puede_importar' => $errors === [] && $validCount > 0,
        ];
    }

    /**
     * Importa filas válidas y reporta fallidas. No es atómico globalmente (por diseño).
     *
     * @param  array<string, mixed>  $plan
     * @return array{importados: int, fallidos: array<int, array<string, mixed>>, importados_detalle: array<int, array<string, mixed>>}
     */
    public function import(array $plan, ?User $user = null): array
    {
        if (! empty($plan['errors'])) {
            throw ValidationException::withMessages([
                'archivo' => 'La vista previa tiene errores. Corrige el archivo y vuelve a subirlo.',
            ]);
        }

        $rows = $plan['rows'] ?? [];
        $imported = 0;
        $failed = [];
        $details = [];

        // Orden determinista: fecha pago, contrato, cuota.
        usort($rows, function ($a, $b) {
            return [$a['fecha_pago'] ?? '', $a['contrato_codigo'] ?? '', $a['cuota_numero'] ?? 0, $a['fila'] ?? 0]
                <=> [$b['fecha_pago'] ?? '', $b['contrato_codigo'] ?? '', $b['cuota_numero'] ?? 0, $b['fila'] ?? 0];
        });

        foreach ($rows as $row) {
            if (! empty($row['errors'])) {
                $failed[] = $this->failRow($row, $row['errors']);

                continue;
            }

            try {
                DB::transaction(function () use ($row, $user) {
                    /** @var Installment $installment */
                    $installment = Installment::query()->with('receivable')->lockForUpdate()->findOrFail($row['cuota_id']);
                    $receivable = $installment->receivable;

                    $errors = $this->validateReceivable($receivable);
                    if ($errors !== []) {
                        throw ValidationException::withMessages(['monto' => implode(' ', $errors)]);
                    }

                    $saldoCuota = max((float) $installment->monto - (float) $installment->monto_pagado, 0);
                    $saldoContrato = max((float) $receivable->saldo_pendiente, 0);
                    $monto = round((float) $row['monto'], 2);
                    if ($saldoCuota <= 0.009) {
                        throw ValidationException::withMessages(['monto' => 'La cuota ya está pagada.']);
                    }
                    if ($monto > $saldoContrato + 0.009) {
                        throw ValidationException::withMessages(['monto' => 'El monto supera el saldo pendiente del contrato ($'.number_format($saldoContrato, 2).').']);
                    }

                    // Validar método (solo opciones permitidas)
                    $method = PaymentMethod::tryFrom((string) $row['metodo']);
                    $allowed = array_keys(PaymentMethod::options());
                    if (! $method || ! in_array($method->value, $allowed, true)) {
                        throw ValidationException::withMessages(['metodo' => 'Método de pago no válido.']);
                    }

                    $this->receivables->registerPayment($receivable, [
                        'monto' => $monto,
                        'fecha_pago' => $row['fecha_pago'],
                        'metodo' => $method->value,
                        'referencia' => $row['referencia'] ?? null,
                        'notas' => $row['notas'] ?? null,
                        'installment_id' => $installment->id,
                    ], $user);
                });

                $imported++;
                $details[] = [
                    'fila' => $row['fila'],
                    'cuota_id' => $row['cuota_id'],
                    'contrato_codigo' => $row['contrato_codigo'] ?? null,
                    'cliente' => $row['cliente'] ?? null,
                    'monto' => $row['monto'],
                ];
            } catch (ValidationException $e) {
                $messages = collect($e->errors())->flatten()->all();
                $failed[] = $this->failRow($row, $messages ?: ['No se pudo registrar el abono.']);
            } catch (\Throwable $e) {
                report($e);
                $failed[] = $this->failRow($row, ['Error inesperado al registrar el abono.']);
            }
        }

        return [
            'importados' => $imported,
            'fallidos' => $failed,
            'importados_detalle' => $details,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function contextFor(?Installment $installment): array
    {
        $receivable = $installment?->receivable;
        $client = $receivable?->client;
        $saldoCuota = $installment ? max((float) $installment->monto - (float) $installment->monto_pagado, 0) : null;

        return [
            'contrato_codigo' => $receivable?->codigo,
            'cliente' => $client?->nombre,
            'documento' => $client?->documento,
            'cuota_numero' => $installment?->numero,
            'fecha_vencimiento' => $installment?->fecha_vencimiento?->format('d/m/Y'),
            'saldo_cuota' => $saldoCuota !== null ? round($saldoCuota, 2) : null,
            'modalidad' => $receivable?->modalidad?->label(),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function validateReceivable(?Receivable $receivable): array
    {
        if (! $receivable) {
            return ['La cuota no pertenece a un contrato válido.'];
        }
        if ($receivable->isIrregular()) {
            return ['El contrato es de Pagos Flexibles y no se importa por este módulo.'];
        }
        if ($receivable->isCancelado()) {
            return ['El contrato está cancelado.'];
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<int, string>  $messages
     * @return array<string, mixed>
     */
    private function failRow(array $row, array $messages): array
    {
        return [
            'fila' => $row['fila'] ?? null,
            'cuota_id' => $row['cuota_id'] ?? null,
            'contrato_codigo' => $row['contrato_codigo'] ?? null,
            'cliente' => $row['cliente'] ?? null,
            'monto' => $row['monto'] ?? null,
            'errores' => array_values($messages),
        ];
    }
}
