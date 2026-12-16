<?php

namespace App\Services;

use App\Enums\PaymentFrequency;
use App\Enums\PaymentMethod;
use App\Enums\ReceivableModality;
use App\Enums\ReceivablePlanType;
use App\Enums\ReceivableStatus;
use App\Models\Installment;
use App\Models\Payment;
use App\Models\Receivable;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReceivableService
{
    public function __construct(
        private readonly AmortizationService $amortization,
        private readonly ReceivableCodeGenerator $codes,
        private readonly MoraService $mora,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?User $user = null): Receivable
    {
        $modalidad = $data['modalidad'] ?? ReceivableModality::Plan;

        if (! $modalidad instanceof ReceivableModality) {
            $modalidad = ReceivableModality::from((string) $modalidad);
        }

        if ($modalidad->isIrregular()) {
            return $this->createIrregular($data, $user);
        }

        return DB::transaction(function () use ($data, $user) {
            $frecuencia = $data['frecuencia'] instanceof PaymentFrequency
                ? $data['frecuencia']
                : PaymentFrequency::from($data['frecuencia']);

            $fechaDesembolso = Carbon::parse($data['fecha_desembolso'] ?? today());
            $tipoPlan = $this->planType($data);
            $plan = $this->amortization->build(
                (float) $data['monto'],
                (float) ($data['tasa_interes_anual'] ?? config('cuentas.tasa_interes_default', 8)),
                (int) ($data['plazo'] ?? 1),
                $frecuencia,
                $data['fecha_primer_pago'] ?? today(),
                $tipoPlan,
            );

            $codigo = filled($data['codigo'] ?? null)
                ? strtoupper(trim((string) $data['codigo']))
                : $this->codes->next($fechaDesembolso->year);

            $receivable = Receivable::create([
                'codigo' => $codigo,
                'client_id' => $data['client_id'],
                'monto' => round((float) $data['monto'], 2),
                'tasa_interes_anual' => $plan['tasa_interes_anual'],
                'plazo' => $plan['plazo'],
                'frecuencia' => $frecuencia->value,
                'modalidad' => ReceivableModality::Plan->value,
                'tipo_plan' => $tipoPlan->value,
                'fecha_desembolso' => $fechaDesembolso->toDateString(),
                'fecha_primer_pago' => Carbon::parse($data['fecha_primer_pago'] ?? today())->toDateString(),
                'cuota' => $plan['cuota'],
                'interes_total' => $plan['interes_total'],
                'total_a_pagar' => $plan['total_a_pagar'],
                'tasa_mora_mensual' => round(
                    (float) ($data['tasa_mora_mensual'] ?? config('cuentas.tasa_mora_default', 5)), 2
                ),
                'estado' => ReceivableStatus::Activo->value,
                'observaciones' => $data['observaciones'] ?? null,
                'created_by' => $user?->id,
            ]);

            foreach ($plan['rows'] as $row) {
                $receivable->installments()->create($row);
            }

            return $receivable->load('installments');
        });
    }

    /**
     * Crea un contrato con un plan de cuotas ya definido (por ejemplo, una
     * importación desde Excel). No recalcula intereses ni capital: guarda las
     * cuotas tal como llegan.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function createFromPlan(array $data, array $rows, ?User $user = null): Receivable
    {
        return DB::transaction(function () use ($data, $rows, $user) {
            $primeraFecha = $rows[0]['fecha_vencimiento'] ?? today();
            $fechaDesembolso = Carbon::parse($data['fecha_desembolso'] ?? $primeraFecha);

            $codigo = filled($data['codigo'] ?? null)
                ? strtoupper(trim((string) $data['codigo']))
                : $this->codes->next($fechaDesembolso->year);

            $receivable = Receivable::create([
                'codigo' => $codigo,
                'client_id' => $data['client_id'],
                'monto' => round((float) $data['monto'], 2),
                'tasa_interes_anual' => round((float) ($data['tasa_interes_anual'] ?? 0), 2),
                'plazo' => count($rows),
                'frecuencia' => PaymentFrequency::Mensual->value,
                'modalidad' => ReceivableModality::Plan->value,
                'tipo_plan' => $this->planType($data)->value,
                'fecha_desembolso' => $fechaDesembolso->toDateString(),
                'fecha_primer_pago' => Carbon::parse($data['fecha_primer_pago'] ?? $primeraFecha)->toDateString(),
                'cuota' => round((float) ($data['cuota'] ?? 0), 2),
                'interes_total' => round((float) ($data['interes_total'] ?? 0), 2),
                'total_a_pagar' => round((float) ($data['total_a_pagar'] ?? 0), 2),
                'tasa_mora_mensual' => round(
                    (float) ($data['tasa_mora_mensual'] ?? config('cuentas.tasa_mora_default', 5)), 2
                ),
                'estado' => ReceivableStatus::Activo->value,
                'observaciones' => $data['observaciones'] ?? null,
                'created_by' => $user?->id,
            ]);

            foreach ($rows as $row) {
                $receivable->installments()->create([
                    'numero' => (int) $row['numero'],
                    'fecha_vencimiento' => $row['fecha_vencimiento'],
                    'monto' => round((float) $row['monto'], 2),
                    'interes' => round((float) $row['interes'], 2),
                    'capital' => round((float) $row['capital'], 2),
                    'saldo_pendiente' => round((float) $row['saldo_pendiente'], 2),
                    'abono_extra' => round((float) ($row['abono_extra'] ?? 0), 2),
                    'monto_pagado' => 0,
                ]);
            }

            return $receivable->load('installments');
        });
    }

    /**
     * Crea una cuenta con pagos flexibles: sin plan de amortización, sin
     * intereses ordinarios y con una única cuota interna en la fecha de
     * vencimiento para calcular la mora y registrar los abonos.
     *
     * @param  array<string, mixed>  $data
     */
    private function createIrregular(array $data, ?User $user): Receivable
    {
        return DB::transaction(function () use ($data, $user) {
            $monto = round((float) $data['monto'], 2);
            $fechaDesembolso = Carbon::parse($data['fecha_desembolso'] ?? today());
            $fechaVencimiento = Carbon::parse(
                $data['fecha_vencimiento'] ?? $data['fecha_primer_pago'] ?? today()
            );
            $plazo = (int) ($data['plazo'] ?? 1);

            $codigo = filled($data['codigo'] ?? null)
                ? strtoupper(trim((string) $data['codigo']))
                : $this->codes->next($fechaDesembolso->year);

            $receivable = Receivable::create([
                'codigo' => $codigo,
                'client_id' => $data['client_id'],
                'monto' => $monto,
                'tasa_interes_anual' => 0,
                'plazo' => $plazo,
                'frecuencia' => PaymentFrequency::Unico->value,
                'modalidad' => ReceivableModality::Irregular->value,
                'tipo_plan' => ReceivablePlanType::Tasa12->value,
                'fecha_desembolso' => $fechaDesembolso->toDateString(),
                'fecha_primer_pago' => $fechaVencimiento->toDateString(),
                'fecha_vencimiento' => $fechaVencimiento->toDateString(),
                'cuota' => 0,
                'interes_total' => 0,
                'total_a_pagar' => $monto,
                'tasa_mora_mensual' => round(
                    (float) ($data['tasa_mora_mensual'] ?? config('cuentas.tasa_mora_default', 5)), 2
                ),
                'estado' => ReceivableStatus::Activo->value,
                'observaciones' => $data['observaciones'] ?? null,
                'created_by' => $user?->id,
            ]);

            $receivable->installments()->create([
                'numero' => 1,
                'fecha_vencimiento' => $fechaVencimiento->toDateString(),
                'monto' => $monto,
                'interes' => 0,
                'capital' => $monto,
                'saldo_pendiente' => $monto,
                'abono_extra' => 0,
                'monto_pagado' => 0,
            ]);

            return $receivable->load('installments');
        });
    }

    /**
     * Registra un abono en dinero, aplicando primero las cuotas más antiguas
     * y luego la mora pendiente de las cuotas vencidas.
     *
     * @param  array<string, mixed>  $data
     */
    public function registerPayment(Receivable $receivable, array $data, ?User $user = null): Payment
    {
        return DB::transaction(function () use ($receivable, $data, $user) {
            /** @var Receivable $receivable */
            $receivable = Receivable::query()->whereKey($receivable->getKey())->lockForUpdate()->firstOrFail();

            if ($receivable->isCancelado()) {
                throw ValidationException::withMessages([
                    'monto' => 'No se pueden registrar abonos en un contrato cancelado.',
                ]);
            }

            $monto = round((float) ($data['monto'] ?? 0), 2);

            if ($monto <= 0) {
                throw ValidationException::withMessages([
                    'monto' => 'Debe ingresar un monto mayor que cero.',
                ]);
            }

            $total = $monto;
            $fechaPago = Carbon::parse($data['fecha_pago'] ?? today())->toDateString();

            $montoMora = round((float) ($data['monto_mora'] ?? 0), 2);

            if ($montoMora < 0) {
                throw ValidationException::withMessages([
                    'monto_mora' => 'El monto para mora no puede ser negativo.',
                ]);
            }

            if ($montoMora > $total) {
                throw ValidationException::withMessages([
                    'monto_mora' => 'El monto para mora no puede superar el total del abono.',
                ]);
            }

            $cuotasMora = $receivable->installments()
                ->whereDate('fecha_vencimiento', '<', $fechaPago)
                ->orderBy('fecha_vencimiento')
                ->orderBy('numero')
                ->lockForUpdate()
                ->get();
            $cuotasMora->each(fn (Installment $installment) => $installment->setRelation('receivable', $receivable));

            // Se calcula antes de distribuir el abono a capital: la mora se
            // determina con el saldo vigente al momento del pago, no después.
            $moraPorCuota = [];
            foreach ($cuotasMora as $cuotaMora) {
                $pendienteCuota = round($this->mora->pendiente($cuotaMora, $fechaPago), 2);

                if ($pendienteCuota > 0) {
                    $moraPorCuota[$cuotaMora->id] = $pendienteCuota;
                }
            }
            $moraPendiente = round(array_sum($moraPorCuota), 2);

            if ($montoMora > $moraPendiente + 0.009) {
                throw ValidationException::withMessages([
                    'monto_mora' => 'El monto para mora no puede superar la mora pendiente de $'
                        .number_format($moraPendiente, 2).'.',
                ]);
            }

            $montoMora = min($montoMora, $moraPendiente);
            $montoCuotas = round($total - $montoMora, 2);
            $saldo = $receivable->saldo_pendiente;

            if ($montoCuotas > $saldo + 0.009) {
                throw ValidationException::withMessages([
                    'monto' => 'El abono no puede superar el saldo pendiente de $'.number_format($saldo, 2).'.',
                ]);
            }

            $montoCuotas = min($montoCuotas, $saldo);

            $metodo = $data['metodo'] ?? PaymentMethod::Efectivo;

            if (! $metodo instanceof PaymentMethod) {
                $metodo = PaymentMethod::tryFrom((string) $metodo) ?? PaymentMethod::Efectivo;
            }

            $payment = Payment::create([
                'receivable_id' => $receivable->id,
                'fecha_pago' => $fechaPago,
                'monto' => $montoCuotas,
                'monto_mora' => $montoMora,
                'metodo' => $metodo->value,
                'referencia' => $data['referencia'] ?? null,
                'notas' => $data['notas'] ?? null,
                'user_id' => $user?->id,
            ]);

            $installments = $receivable->installments()
                ->whereColumn('monto_pagado', '<', 'monto')
                ->orderBy('numero')
                ->lockForUpdate()
                ->get();

            $targetId = isset($data['installment_id']) ? (int) $data['installment_id'] : null;

            if ($targetId !== null) {
                $installments = $installments
                    ->sortBy(fn (Installment $installment) => $installment->id === $targetId ? 0 : 1)
                    ->values();
            }

            $restante = $montoCuotas;

            foreach ($installments as $installment) {
                if ($restante <= 0.004) {
                    break;
                }

                $saldoCuota = round((float) $installment->monto - (float) $installment->monto_pagado, 2);

                if ($saldoCuota <= 0) {
                    continue;
                }

                $aplicado = round(min($restante, $saldoCuota), 2);

                if ($aplicado <= 0) {
                    continue;
                }

                // La base se toma antes de aplicar el abono. Si la cuota queda
                // saldada fuera de término, se guarda para que la mora siga contando
                // días hasta que se pague. Si el pago fue a tiempo (o antes), no debe
                // generarse mora aunque se registre tardíamente.
                $baseCuota = $this->mora->base($installment);
                $installment->mora_fecha_hasta = null;

                $payment->allocations()->create([
                    'installment_id' => $installment->id,
                    'monto' => $aplicado,
                    'tipo' => 'cuota',
                ]);

                $installment->monto_pagado = round((float) $installment->monto_pagado + $aplicado, 2);

                if ($installment->saldo <= 0) {
                    $fechaVencimiento = Carbon::parse($installment->fecha_vencimiento)->startOfDay();
                    $pagoATiempo = Carbon::parse($fechaPago)->startOfDay()->lte($fechaVencimiento);

                    if ($pagoATiempo) {
                        $installment->mora_base = null;
                        $installment->mora_fecha_hasta = null;
                    } elseif ($baseCuota > 0) {
                        $this->mora->guardarBase($installment, $baseCuota);
                    }
                }

                $installment->save();

                $restante = round($restante - $aplicado, 2);
            }

            if ($montoMora > 0.004) {
                $moraRestante = $montoMora;

                foreach ($cuotasMora as $installment) {
                    if ($moraRestante <= 0.004) {
                        break;
                    }

                    $pendienteCuota = $moraPorCuota[$installment->id] ?? 0.0;

                    if ($pendienteCuota <= 0.004) {
                        continue;
                    }

                    $aplicado = round(min($moraRestante, $pendienteCuota), 2);

                    if ($aplicado <= 0) {
                        continue;
                    }

                    $installment->refresh()->setRelation('receivable', $receivable);

                    $payment->allocations()->create([
                        'installment_id' => $installment->id,
                        'monto' => $aplicado,
                        'tipo' => 'mora',
                    ]);

                    $installment->mora_pagada = round((float) $installment->mora_pagada + $aplicado, 2);
                    $this->mora->cerrar($installment, $fechaPago);
                    $installment->save();

                    $moraRestante = round($moraRestante - $aplicado, 2);
                }
            }

            $receivable->refresh();
            $this->syncStatus($receivable);

            return $payment->load(['installments', 'user']);
        });
    }

    public function deletePayment(Payment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $payment->load('allocations.installment');
            $receivable = $payment->receivable;

            foreach ($payment->allocations as $allocation) {
                $installment = $allocation->installment;

                if (! $installment) {
                    continue;
                }

                if ($allocation->tipo === 'mora') {
                    $installment->mora_pagada = max(
                        0,
                        round((float) $installment->mora_pagada - (float) $allocation->monto, 2)
                    );
                } else {
                    $installment->monto_pagado = max(
                        0,
                        round((float) $installment->monto_pagado - (float) $allocation->monto, 2)
                    );
                }

                $this->mora->sincronizarAlRevertir($installment);
                $installment->save();
            }

            $payment->allocations()->delete();
            $payment->delete();

            if ($receivable) {
                $receivable->refresh();
                $this->syncStatus($receivable);
            }
        });
    }

    public function cancel(Receivable $receivable, ?string $motivo = null): void
    {
        if ($receivable->isPagado()) {
            throw ValidationException::withMessages([
                'estado' => 'No se puede cancelar un contrato que ya está pagado.',
            ]);
        }

        $observaciones = trim(collect([
            $receivable->observaciones,
            $motivo ? 'Cancelado: '.$motivo : null,
        ])->filter()->implode("\n"));

        $receivable->update([
            'estado' => ReceivableStatus::Cancelado->value,
            'observaciones' => $observaciones !== '' ? $observaciones : null,
        ]);
    }

    /**
     * Exonera la mora pendiente de un contrato pagado en su totalidad. No se
     * registra como pago: la mora deja de cobrarse y la cuenta queda cerrada
     * (sin cambiar su estado).
     */
    public function exonerarMora(Receivable $receivable, ?User $user = null, ?string $motivo = null): float
    {
        if ($receivable->isCancelado()) {
            throw ValidationException::withMessages([
                'estado' => 'No se puede exonerar la mora de un contrato cancelado.',
            ]);
        }

        if ((float) $receivable->saldo_pendiente > 0.009) {
            throw ValidationException::withMessages([
                'estado' => 'La mora solo se puede exonerar cuando el contrato está pagado en su totalidad.',
            ]);
        }

        $hasta = today();
        $totales = $this->mora->totales($receivable, $hasta);

        if ($totales['pendiente'] <= 0.004) {
            throw ValidationException::withMessages([
                'estado' => 'El contrato no tiene mora pendiente por exonerar.',
            ]);
        }

        return DB::transaction(function () use ($receivable, $user, $motivo, $hasta) {
            $exonerada = $this->mora->exonerar($receivable, $hasta);

            $registro = 'Mora exonerada el '.$hasta->format('d/m/Y')
                .' por $'.number_format($exonerada, 2)
                .($user !== null ? ' ('.$user->name.')' : '')
                .($motivo !== null && trim($motivo) !== '' ? ': '.trim($motivo) : '');

            $observaciones = trim(collect([
                $receivable->observaciones,
                $registro,
            ])->filter()->implode("\n"));

            $receivable->update(['observaciones' => $observaciones !== '' ? $observaciones : null]);

            $receivable->refresh();
            $this->syncStatus($receivable);

            return $exonerada;
        });
    }

    public function delete(Receivable $receivable): void
    {
        if ($receivable->payments()->exists()) {
            throw ValidationException::withMessages([
                'estado' => 'No se puede eliminar un contrato con abonos registrados. Cámbialo a cancelado.',
            ]);
        }

        $receivable->delete();
    }

    public function syncStatus(Receivable $receivable): void
    {
        if ($receivable->isCancelado()) {
            return;
        }

        $estado = $receivable->saldo_pendiente <= 0.009
            ? ReceivableStatus::Pagado
            : ReceivableStatus::Activo;

        if ($receivable->estado !== $estado) {
            $receivable->update(['estado' => $estado->value]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function planType(array $data): ReceivablePlanType
    {
        $tipo = $data['tipo_plan'] ?? ReceivablePlanType::Tasa12;

        if (! $tipo instanceof ReceivablePlanType) {
            $tipo = ReceivablePlanType::tryFrom((string) $tipo) ?? ReceivablePlanType::Tasa12;
        }

        return $tipo;
    }
}
