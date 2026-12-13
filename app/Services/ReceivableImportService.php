<?php

namespace App\Services;

use App\Enums\ClientType;
use App\Enums\PaymentMethod;
use App\Enums\ReceivableModality;
use App\Models\Client;
use App\Models\Receivable;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Convierte un plan de pagos leído de Excel en un cliente y un contrato por
 * cobrar. Las cuotas se guardan tal como vienen en el archivo: no se
 * recalculan intereses ni capital.
 */
class ReceivableImportService
{
    public function __construct(
        private readonly ReceivableService $receivables,
        private readonly MoraService $mora,
    ) {}

    /**
     * @param  array<string, mixed>  $parsed
     * @return array<string, mixed>
     */
    public function prepare(array $parsed, ClientType $tipo, string $archivo): array
    {
        $errors = $parsed['errors'];
        $warnings = $parsed['warnings'];

        $nombre = trim((string) ($parsed['nombre'] ?? ''));

        if (mb_strlen($nombre) < 3) {
            $errors[] = 'El nombre del cliente debe tener al menos 3 caracteres.';
        }
        $existente = null;
        $dui = null;
        $nit = null;
        $nrc = null;
        $representante = null;

        if ($tipo->isNatural()) {
            $dui = $this->normalizeDui($parsed['dui'] ?? null);

            if ($dui === null) {
                $errors[] = 'La hoja no contiene un DUI válido y el cliente es persona natural.';
            } else {
                $existente = Client::query()->where('dui', $dui)->first();

                if ($existente !== null && ! $existente->tipo->isNatural()) {
                    $errors[] = 'Ya existe un cliente ('.$existente->nombre.') con el DUI '.$dui
                        .', pero es persona jurídica. Revisa el tipo seleccionado.';
                    $existente = null;
                }

                if ($existente !== null) {
                    $warnings[] = 'El cliente '.$existente->nombre.' ya existe (DUI '.$dui.'); se reutilizará.';
                }
            }

            if (filled($parsed['nit'] ?? null) || filled($parsed['nrc'] ?? null) || filled($parsed['representante_legal'] ?? null)) {
                $warnings[] = 'La hoja incluye NIT, NRC o representante legal; se ignoran porque el cliente es persona natural.';
            }
        } else {
            $nit = $this->cleanNit($parsed['nit'] ?? null);

            if ($nit !== null) {
                $existente = Client::query()->where('nit', $nit)->first();

                if ($existente !== null && ! $existente->tipo->isJuridica()) {
                    $errors[] = 'Ya existe un cliente ('.$existente->nombre.') con el NIT '.$nit
                        .', pero es persona natural. Revisa el tipo seleccionado.';
                    $existente = null;
                }
            } elseif ($nombre !== '') {
                $existente = Client::query()
                    ->where('tipo', ClientType::Juridica->value)
                    ->where('nombre', $nombre)
                    ->first();
            }

            if ($existente !== null) {
                $warnings[] = 'El cliente '.$existente->nombre.' ya existe; se reutilizará.';
                $nit = $existente->nit;
                $nrc = $existente->nrc;
                $representante = $existente->representante_legal;
            } else {
                $nrc = filled($parsed['nrc'] ?? null) ? trim((string) $parsed['nrc']) : 'PENDIENTE';
                $representante = filled($parsed['representante_legal'] ?? null)
                    ? trim((string) $parsed['representante_legal'])
                    : 'PENDIENTE';
                $nit = $nit ?? $this->nextPlaceholderNit();

                if (blank($parsed['nit'] ?? null) || blank($parsed['nrc'] ?? null) || blank($parsed['representante_legal'] ?? null)) {
                    $warnings[] = 'La hoja no trae NIT, NRC o representante legal completos; se usarán datos provisionales (NIT '
                        .$nit.'). Puedes editarlos después en Clientes.';
                }
            }

            if (filled($parsed['dui'] ?? null)) {
                $warnings[] = 'La hoja incluye DUI; se ignora porque el cliente es persona jurídica.';
            }
        }

        $rows = $parsed['rows'];
        $totales = $parsed['totales'];
        $plazo = (int) $totales['cuotas'];
        $primeraFecha = $totales['primera_fecha'];

        // La fecha de desembolso se toma del Excel; si no viene, se calcula un
        // periodo mensual antes de la primera cuota (la vista previa la muestra
        // y permite ajustarla).
        $fechaDesembolso = $parsed['fecha_desembolso'] ?? null;
        $fechaDesembolsoCalculada = false;

        if ($fechaDesembolso === null && $primeraFecha !== null) {
            $fechaDesembolso = Carbon::parse($primeraFecha)->subMonthsNoOverflow()->toDateString();
            $fechaDesembolsoCalculada = true;
        }

        if ($fechaDesembolso !== null && $primeraFecha !== null
            && Carbon::parse($fechaDesembolso)->gt(Carbon::parse($primeraFecha))) {
            $warnings[] = 'La fecha de desembolso ('.Carbon::parse($fechaDesembolso)->format('d/m/Y')
                .') es posterior a la primera fecha de pago ('.Carbon::parse($primeraFecha)->format('d/m/Y')
                .'). Ajusta la fecha en la vista previa antes de confirmar.';
        }

        $duplicado = null;

        if ($errors === [] && $existente !== null && $rows !== [] && $primeraFecha !== null) {
            $duplicado = Receivable::query()
                ->where('client_id', $existente->id)
                ->where('modalidad', ReceivableModality::Plan->value)
                ->whereDate('fecha_primer_pago', $primeraFecha)
                ->where('plazo', $plazo)
                ->where('monto', (float) $parsed['monto'])
                ->where('tasa_interes_anual', (float) $parsed['tasa_interes_anual'])
                ->first();

            if ($duplicado !== null) {
                $warnings[] = 'Ya existe el contrato '.$duplicado->codigo
                    .' con el mismo cliente, monto, tasa, plazo y primera fecha; no se importará.';
            }
        }

        $tasa = (float) ($parsed['tasa_interes_anual'] ?? 0);

        return [
            'token' => Str::random(40),
            'created_at' => now()->toIso8601String(),
            'archivo' => $archivo,
            'hoja' => $parsed['hoja'],
            'hojas' => $parsed['hojas'],
            'fecha_desembolso_calculada' => $fechaDesembolsoCalculada,
            'tipo' => $tipo->value,
            'tipo_label' => $tipo->label(),
            'cliente' => [
                'id' => $existente?->id,
                'existente' => $existente !== null,
                'nombre' => $nombre,
                'dui' => $dui,
                'nit' => $nit,
                'nrc' => $nrc,
                'representante_legal' => $representante,
            ],
            'contrato' => [
                'monto' => round((float) $parsed['monto'], 2),
                'tasa_interes_anual' => $tasa,
                'plazo' => $plazo,
                'cuota' => $rows[0]['monto'] ?? 0.0,
                'total_a_pagar' => (float) $totales['monto'],
                'interes_total' => (float) $totales['interes'],
                'capital_total' => (float) $totales['capital'],
                'fecha_primer_pago' => $primeraFecha,
                'fecha_desembolso' => $fechaDesembolso,
                'observaciones' => $parsed['concepto'] ?? null,
            ],
            'rows' => $rows,
            'totales' => $totales,
            'duplicado' => $duplicado?->codigo,
            'errors' => array_values(array_unique($errors)),
            'warnings' => array_values(array_unique($warnings)),
            'puede_importar' => $errors === [] && $duplicado === null,
        ];
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    public function import(array $plan, ?User $user = null): Receivable
    {
        if (! empty($plan['errors']) || ! empty($plan['duplicado'])) {
            throw ValidationException::withMessages([
                'archivo' => 'La vista previa tiene errores o el contrato ya existe. Corrige el archivo y vuelve a subirlo.',
            ]);
        }

        $rows = $plan['rows'];
        $contrato = $plan['contrato'];
        $monto = round((float) $contrato['monto'], 2);

        // Se compara el capital exacto del Excel: sumar cada cuota ya
        // redondeada a centavos puede exceder el monto por redondeo.
        $totalCapital = round((float) ($plan['totales']['capital_exacto']
            ?? array_sum(array_column($rows, 'capital'))), 2);

        if ($totalCapital > $monto + 0.005) {
            throw ValidationException::withMessages([
                'archivo' => 'El capital de las cuotas ($'.number_format($totalCapital, 2)
                    .') supera el monto del préstamo ($'.number_format($monto, 2).').',
            ]);
        }

        return DB::transaction(function () use ($plan, $rows, $contrato, $user) {
            $client = $this->resolveClient($plan['cliente'], ClientType::from($plan['tipo']));

            $receivable = $this->receivables->createFromPlan([
                'client_id' => $client->id,
                'monto' => (float) $contrato['monto'],
                'tasa_interes_anual' => (float) $contrato['tasa_interes_anual'],
                'fecha_desembolso' => $contrato['fecha_desembolso'],
                'fecha_primer_pago' => $contrato['fecha_primer_pago'],
                'cuota' => (float) $contrato['cuota'],
                'interes_total' => (float) $contrato['interes_total'],
                'total_a_pagar' => (float) $contrato['total_a_pagar'],
                'observaciones' => $contrato['observaciones'],
            ], $rows, $user);

            foreach ($rows as $row) {
                if (! $row['pagada']) {
                    continue;
                }

                $installment = $receivable->installments()
                    ->where('numero', $row['numero'])
                    ->first();

                if ($installment === null) {
                    continue;
                }

                $this->receivables->registerPayment($receivable, [
                    'monto' => (float) $row['monto'],
                    'fecha_pago' => $row['fecha_vencimiento'],
                    'metodo' => PaymentMethod::Efectivo->value,
                    'notas' => 'Importado del Excel (fila '.$row['fila'].').',
                    'installment_id' => $installment->id,
                ], $user);

                $installment->refresh();
                $this->mora->cerrar($installment, $row['fecha_vencimiento']);
                $installment->save();
            }

            $receivable->refresh();
            $this->receivables->syncStatus($receivable);

            return $receivable->fresh(['installments', 'client']);
        });
    }

    /**
     * @param  array<string, mixed>  $cliente
     */
    private function resolveClient(array $cliente, ClientType $tipo): Client
    {
        if (filled($cliente['id'] ?? null)) {
            return Client::query()->findOrFail($cliente['id']);
        }

        $data = [
            'tipo' => $tipo->value,
            'nombre' => $cliente['nombre'],
            'activo' => true,
        ];

        if ($tipo->isNatural()) {
            $data['dui'] = $cliente['dui'];
        } else {
            $data['nit'] = $cliente['nit'];
            $data['nrc'] = $cliente['nrc'];
            $data['representante_legal'] = $cliente['representante_legal'];
        }

        return Client::create($data);
    }

    private function normalizeDui(mixed $value): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $value);

        if ($digits === null || strlen($digits) !== 9) {
            return null;
        }

        return substr($digits, 0, 8).'-'.substr($digits, 8, 1);
    }

    private function cleanNit(mixed $value): ?string
    {
        $nit = trim((string) $value);

        if ($nit === '') {
            return null;
        }

        return mb_substr($nit, 0, 20);
    }

    private function nextPlaceholderNit(): string
    {
        $prefijo = 'SIN-NIT-';
        $ultimo = Client::query()
            ->where('nit', 'like', $prefijo.'%')
            ->pluck('nit')
            ->map(fn (string $nit) => (int) substr($nit, strlen($prefijo)))
            ->max() ?? 0;

        $siguiente = $ultimo + 1;

        do {
            $candidato = $prefijo.str_pad((string) $siguiente, 4, '0', STR_PAD_LEFT);
            $siguiente++;
        } while (Client::query()->where('nit', $candidato)->exists());

        return $candidato;
    }
}
