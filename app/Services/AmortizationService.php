<?php

namespace App\Services;

use App\Enums\PaymentFrequency;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class AmortizationService
{
    /**
     * Genera el plan de pagos con la lógica de amortización de interesmoratorio.xlsx:
     * tasa mensual = tasa anual / 12, cuota = PMT y vencimientos mensuales
     * anclados al día del primer pago (equivalente a EDATE).
     *
     * Los totales se calculan con el PMT exacto del Excel. Todas las cuotas
     * salvo la última usan ese PMT redondeado; la última absorbe los centavos
     * sobrantes para que capital, intereses y cuotas cuadren con los totales.
     *
     * Las frecuencias semanal, bisemanal y quincenal se conservan solo para
     * contratos heredados; no alteran el cálculo del plan.
     *
     * @return array{
     *     cuota: float,
     *     interes_total: float,
     *     total_a_pagar: float,
     *     plazo: int,
     *     tasa_interes_anual: float,
     *     rows: array<int, array<string, mixed>>
     * }
     */
    public function build(
        float $monto,
        float $tasaInteresAnual,
        int $plazo,
        PaymentFrequency $frecuencia,
        CarbonInterface|string $fechaPrimerPago,
    ): array {
        $monto = round($monto, 2);
        $tasaInteresAnual = round($tasaInteresAnual, 2);
        $plazo = max(1, $frecuencia->isSinglePayment() ? 1 : $plazo);

        $tasaPeriodo = $tasaInteresAnual / 100 / 12;

        $pagoExacto = $tasaPeriodo > 0
            ? ($monto * $tasaPeriodo) / (1 - pow(1 + $tasaPeriodo, -$plazo))
            : $monto / $plazo;
        $cuotaObjetivo = round($pagoExacto, 2);
        $totalPagar = round($pagoExacto * $plazo, 2);
        $interesTotal = round($totalPagar - $monto, 2);

        $saldoExacto = $monto;
        $saldoMostrado = $monto;
        $fechaBase = Carbon::parse($fechaPrimerPago)->startOfDay();
        $rows = [];

        for ($numero = 1; $numero <= $plazo; $numero++) {
            $fechaVencimiento = $fechaBase->copy()->addMonthsNoOverflow($numero - 1);

            $interesExacto = $saldoExacto * $tasaPeriodo;
            $capitalExacto = $numero === $plazo
                ? $saldoExacto
                : $pagoExacto - $interesExacto;

            $interes = round($interesExacto, 2);
            $capital = $numero === $plazo
                ? 0.0
                : round($cuotaObjetivo - $interes, 2);

            if ($numero < $plazo) {
                if ($capital > $saldoMostrado) {
                    $capital = $saldoMostrado;
                }

                if ($capital < 0) {
                    $capital = 0.0;
                }

                $saldoMostrado = round($saldoMostrado - $capital, 2);
            }

            $rows[] = [
                'numero' => $numero,
                'fecha_vencimiento' => $fechaVencimiento->toDateString(),
                'monto' => $numero === $plazo
                    ? round($interes + $capital, 2)
                    : $cuotaObjetivo,
                'interes' => $interes,
                'capital' => $capital,
                'saldo_pendiente' => $numero === $plazo
                    ? 0.0
                    : max($saldoMostrado, 0),
                'abono_extra' => 0,
                'monto_pagado' => 0,
            ];

            $saldoExacto -= $capitalExacto;
        }

        $capitales = array_column($rows, 'capital');
        $intereses = array_column($rows, 'interes');
        array_pop($capitales);
        array_pop($intereses);

        $ultimaFila = count($rows) - 1;

        $rows[$ultimaFila]['capital'] = round($monto - round(array_sum($capitales), 2), 2);
        $rows[$ultimaFila]['interes'] = round($interesTotal - round(array_sum($intereses), 2), 2);
        $rows[$ultimaFila]['monto'] = round(
            $rows[$ultimaFila]['capital'] + $rows[$ultimaFila]['interes'],
            2,
        );
        $rows[$ultimaFila]['saldo_pendiente'] = 0.0;

        return [
            'cuota' => $cuotaObjetivo,
            'interes_total' => $interesTotal,
            'total_a_pagar' => $totalPagar,
            'plazo' => $plazo,
            'tasa_interes_anual' => $tasaInteresAnual,
            'rows' => $rows,
        ];
    }
}
