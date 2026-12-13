<?php

namespace Tests\Feature;

use App\Enums\ClientType;
use App\Enums\InstallmentStatus;
use App\Enums\ReceivableModality;
use App\Enums\ReceivableStatus;
use App\Imports\ReceivablePlanParser;
use App\Models\Client;
use App\Models\Payment;
use App\Models\Receivable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReceivablePlanImportTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var array<int, string>
     */
    private array $temporales = [];

    protected function tearDown(): void
    {
        foreach ($this->temporales as $path) {
            $directorio = dirname($path);

            if (is_file($path)) {
                @unlink($path);
            }

            if (is_dir($directorio) && ! (new \FilesystemIterator($directorio))->valid()) {
                @rmdir($directorio);
            }
        }

        parent::tearDown();
    }

    #[Test]
    public function the_parser_reads_labels_table_and_formula_values(): void
    {
        $path = $this->workbook(['hojas' => 2, 'nota_debajo' => 'Fin del plan de pagos']);

        $parsed = (new ReceivablePlanParser)->parse($path);

        $this->assertSame([], $parsed['errors']);
        $this->assertSame('Persona de Prueba', $parsed['nombre']);
        $this->assertSame('01234567-8', $parsed['dui']);
        $this->assertSame('Préstamo personal', $parsed['concepto']);
        $this->assertSame(8.0, $parsed['tasa_interes_anual']);
        $this->assertSame(300.0, $parsed['monto']);
        $this->assertSame(3, $parsed['plazo_declarado']);
        $this->assertSame('2026-01-10', $parsed['fecha_desembolso']);
        $this->assertCount(3, $parsed['rows']);

        $primera = $parsed['rows'][0];
        $this->assertSame(100.0, $primera['monto']);
        $this->assertSame(2.0, $primera['interes']);
        $this->assertSame(98.0, $primera['capital']);
        $this->assertSame('2026-01-15', $primera['fecha_vencimiento']);
        $this->assertTrue($primera['pagada']);

        $this->assertSame('2026-02-15', $parsed['rows'][1]['fecha_vencimiento']);
        $this->assertSame('2026-03-15', $parsed['rows'][2]['fecha_vencimiento']);
        $this->assertSame(300.0, $parsed['totales']['capital']);
        $this->assertSame(304.04, $parsed['totales']['monto']);
        $this->assertSame(1, $parsed['totales']['pagadas']);
        $this->assertNotEmpty($parsed['warnings']);
        $this->assertStringContainsString('solo se importa la primera', implode(' ', $parsed['warnings']));
    }

    #[Test]
    public function a_receivable_and_a_natural_client_are_imported_with_the_exact_installments(): void
    {
        $admin = User::factory()->admin()->create();
        $archivo = $this->uploadedWorkbook();

        $preview = $this->actingAs($admin)->post(route('receivables.import.preview'), [
            'tipo' => ClientType::Natural->value,
            'archivo' => $archivo,
        ]);

        $preview->assertOk();
        $preview->assertSee('Vista previa de importación');
        $preview->assertSee('Confirmar e importar');

        $plan = $this->app['session']->get('receivables.import');
        $this->assertIsArray($plan);
        $this->assertSame([], $plan['errors']);
        $this->assertTrue($plan['puede_importar']);

        $confirm = $this->actingAs($admin)->post(route('receivables.import.store'), [
            'token' => $plan['token'],
            'fecha_desembolso' => $plan['contrato']['fecha_desembolso'],
        ]);

        $receivable = Receivable::query()->firstOrFail();

        $confirm->assertRedirect(route('receivables.show', $receivable));
        $confirm->assertSessionHas('success');

        $cliente = Client::query()->firstOrFail();
        $this->assertSame(ClientType::Natural, $cliente->tipo);
        $this->assertSame('Persona de Prueba', $cliente->nombre);
        $this->assertSame('01234567-8', $cliente->dui);
        $this->assertNull($cliente->nit);

        $this->assertSame(ReceivableModality::Plan, $receivable->modalidad);
        $this->assertSame(ReceivableStatus::Activo, $receivable->estado);
        $this->assertSame('Préstamo personal', $receivable->observaciones);
        $this->assertSame('2026-01-10', $receivable->fecha_desembolso->toDateString());
        $this->assertSame(3, $receivable->plazo);
        $this->assertEqualsWithDelta(300, (float) $receivable->monto, 0.001);
        $this->assertEqualsWithDelta(8, (float) $receivable->tasa_interes_anual, 0.001);
        $this->assertEqualsWithDelta(304.04, (float) $receivable->total_a_pagar, 0.001);
        $this->assertEqualsWithDelta(4.04, (float) $receivable->interes_total, 0.001);

        $cuotas = $receivable->installments()->orderBy('numero')->get();
        $this->assertCount(3, $cuotas);
        $this->assertSame('2026-01-15', $cuotas[0]->fecha_vencimiento->toDateString());
        $this->assertEqualsWithDelta(98, (float) $cuotas[0]->capital, 0.001);
        $this->assertEqualsWithDelta(202, (float) $cuotas[0]->saldo_pendiente, 0.001);
        $this->assertEqualsWithDelta(98.65, (float) $cuotas[1]->capital, 0.001);
        $this->assertEqualsWithDelta(103.35, (float) $cuotas[2]->capital, 0.001);

        $this->assertSame(InstallmentStatus::Pagada, $cuotas[0]->estado);
        $this->assertSame(InstallmentStatus::Vencida, $cuotas[1]->estado);
        $this->assertEqualsWithDelta(100, (float) $cuotas[0]->monto_pagado, 0.001);
        $this->assertNotNull($cuotas[0]->mora_fecha_hasta);

        $payment = Payment::query()->firstOrFail();
        $this->assertSame($receivable->id, $payment->receivable_id);
        $this->assertEqualsWithDelta(100, (float) $payment->monto, 0.001);
        $this->assertSame('2026-01-15', $payment->fecha_pago->toDateString());
        $this->assertStringContainsString('Importado del Excel', (string) $payment->notas);
        $this->assertCount(1, $payment->allocations);

        $this->assertDatabaseCount('clients', 1);
        $this->assertDatabaseCount('receivables', 1);
        $this->assertDatabaseCount('installments', 3);
    }

    #[Test]
    public function a_juridica_client_without_documents_uses_provisional_data(): void
    {
        $admin = User::factory()->admin()->create();
        $archivo = $this->uploadedWorkbook([
            'nombre' => 'Comercial Ejemplo S.A. de C.V.',
            'dui' => null,
        ]);

        $this->actingAs($admin)->post(route('receivables.import.preview'), [
            'tipo' => ClientType::Juridica->value,
            'archivo' => $archivo,
        ])->assertOk();

        $plan = $this->app['session']->get('receivables.import');
        $this->assertTrue($plan['puede_importar']);

        $this->actingAs($admin)->post(route('receivables.import.store'), [
            'token' => $plan['token'],
            'fecha_desembolso' => $plan['contrato']['fecha_desembolso'],
        ])->assertRedirect();

        $cliente = Client::query()->firstOrFail();

        $this->assertSame(ClientType::Juridica, $cliente->tipo);
        $this->assertSame('Comercial Ejemplo S.A. de C.V.', $cliente->nombre);
        $this->assertSame('SIN-NIT-0001', $cliente->nit);
        $this->assertSame('PENDIENTE', $cliente->nrc);
        $this->assertSame('PENDIENTE', $cliente->representante_legal);
        $this->assertNull($cliente->dui);

        $this->assertContains(
            'La hoja no trae NIT, NRC o representante legal completos; se usarán datos provisionales (NIT SIN-NIT-0001). Puedes editarlos después en Clientes.',
            $plan['warnings'],
        );
    }

    #[Test]
    public function the_disbursement_date_is_calculated_when_the_workbook_omits_it(): void
    {
        $admin = User::factory()->admin()->create();
        $archivo = $this->uploadedWorkbook(['fecha_desembolso' => null]);

        $preview = $this->actingAs($admin)->post(route('receivables.import.preview'), [
            'tipo' => ClientType::Natural->value,
            'archivo' => $archivo,
        ]);

        $preview->assertOk();
        $preview->assertSee('Calculada un mes antes de la primera cuota');
        $preview->assertSee('Se calculó un mes antes de la primera cuota; puedes cambiarla.');

        $plan = $this->app['session']->get('receivables.import');
        $this->assertTrue($plan['fecha_desembolso_calculada']);
        $this->assertSame('2025-12-15', $plan['contrato']['fecha_desembolso']);

        $this->actingAs($admin)->post(route('receivables.import.store'), [
            'token' => $plan['token'],
            'fecha_desembolso' => '2025-12-01',
        ])->assertRedirect();

        $receivable = Receivable::query()->firstOrFail();
        $this->assertSame('2025-12-01', $receivable->fecha_desembolso->toDateString());
    }

    #[Test]
    public function the_disbursement_date_cannot_be_after_the_first_payment(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('receivables.import.preview'), [
            'tipo' => ClientType::Natural->value,
            'archivo' => $this->uploadedWorkbook(),
        ])->assertOk();

        $plan = $this->app['session']->get('receivables.import');

        $response = $this->actingAs($admin)->post(route('receivables.import.store'), [
            'token' => $plan['token'],
            'fecha_desembolso' => '2026-02-01',
        ]);

        $response->assertOk();
        $response->assertSee('La fecha de desembolso no puede ser posterior a la primera fecha de pago (15/01/2026).');
        $response->assertSee('Confirmar e importar');

        $this->assertDatabaseCount('receivables', 0);
        $this->assertDatabaseCount('clients', 0);
    }

    #[Test]
    public function a_missing_disbursement_date_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('receivables.import.preview'), [
            'tipo' => ClientType::Natural->value,
            'archivo' => $this->uploadedWorkbook(),
        ])->assertOk();

        $plan = $this->app['session']->get('receivables.import');

        $response = $this->actingAs($admin)->post(route('receivables.import.store'), [
            'token' => $plan['token'],
        ]);

        $response->assertOk();
        $response->assertSee('Indica la fecha de desembolso.');

        $this->assertDatabaseCount('receivables', 0);
    }

    #[Test]
    public function an_existing_natural_client_is_reused(): void
    {
        $admin = User::factory()->admin()->create();
        $existente = Client::factory()->create([
            'tipo' => ClientType::Natural,
            'nombre' => 'Persona de Prueba',
            'dui' => '01234567-8',
        ]);

        $archivo = $this->uploadedWorkbook();

        $this->actingAs($admin)->post(route('receivables.import.preview'), [
            'tipo' => ClientType::Natural->value,
            'archivo' => $archivo,
        ])->assertOk();

        $plan = $this->app['session']->get('receivables.import');
        $this->assertTrue($plan['cliente']['existente']);
        $this->assertSame($existente->id, $plan['cliente']['id']);
        $this->assertTrue($plan['puede_importar']);

        $this->actingAs($admin)->post(route('receivables.import.store'), [
            'token' => $plan['token'],
            'fecha_desembolso' => $plan['contrato']['fecha_desembolso'],
        ])->assertRedirect();

        $this->assertDatabaseCount('clients', 1);
        $this->assertSame($existente->id, Receivable::query()->firstOrFail()->client_id);
    }

    #[Test]
    public function capital_greater_than_the_loan_amount_blocks_the_import(): void
    {
        $admin = User::factory()->admin()->create();
        $archivo = $this->uploadedWorkbook([
            'rows' => [
                ['fecha' => '2026-01-15', 'numero' => 1, 'monto' => 200, 'interes' => 2, 'capital' => 198, 'saldo' => 152, 'extra' => 0, 'estatus' => ''],
                ['fecha' => '2026-02-15', 'numero' => 2, 'monto' => 150, 'interes' => 0.65, 'capital' => 149.35, 'saldo' => 2.65, 'extra' => 0, 'estatus' => ''],
                ['fecha' => '2026-03-15', 'numero' => 3, 'monto' => 10, 'interes' => 0.04, 'capital' => 9.96, 'saldo' => 0, 'extra' => 0, 'estatus' => ''],
            ],
        ]);

        $preview = $this->actingAs($admin)->post(route('receivables.import.preview'), [
            'tipo' => ClientType::Natural->value,
            'archivo' => $archivo,
        ]);

        $preview->assertOk();
        $preview->assertSee('Errores que impiden importar');
        $preview->assertSee('supera el monto del préstamo');
        $preview->assertDontSee('Confirmar e importar');

        $plan = $this->app['session']->get('receivables.import');
        $this->assertFalse($plan['puede_importar']);

        $this->actingAs($admin)->post(route('receivables.import.store'), [
            'token' => $plan['token'],
        ])->assertRedirect(route('receivables.import.create'))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('receivables', 0);
        $this->assertDatabaseCount('clients', 0);
    }

    #[Test]
    public function cent_rounding_in_the_schedule_does_not_block_the_import(): void
    {
        $admin = User::factory()->admin()->create();
        $archivo = $this->uploadedWorkbook([
            'monto' => 300,
            'rows' => [
                ['fecha' => '2026-01-15', 'numero' => 1, 'monto' => 100, 'interes' => 2, 'capital' => 100.006, 'saldo' => 199.994, 'extra' => 0, 'estatus' => ''],
                ['fecha' => '2026-02-15', 'numero' => 2, 'monto' => 100, 'interes' => 1.34, 'capital' => 100.006, 'saldo' => 99.988, 'extra' => 0, 'estatus' => ''],
                ['fecha' => '2026-03-15', 'numero' => 3, 'monto' => 100, 'interes' => 0.67, 'capital' => 99.988, 'saldo' => 0, 'extra' => 0, 'estatus' => ''],
            ],
        ]);

        $preview = $this->actingAs($admin)->post(route('receivables.import.preview'), [
            'tipo' => ClientType::Natural->value,
            'archivo' => $archivo,
        ]);

        $preview->assertOk();
        $preview->assertDontSee('Errores que impiden importar');
        $preview->assertSee('por redondeo');
        $preview->assertSee('Confirmar e importar');

        $plan = $this->app['session']->get('receivables.import');
        $this->assertTrue($plan['puede_importar']);
        $this->assertEqualsWithDelta(300.0, $plan['totales']['capital_exacto'], 0.001);
        $this->assertEqualsWithDelta(300.01, $plan['totales']['capital'], 0.001);

        $this->actingAs($admin)->post(route('receivables.import.store'), [
            'token' => $plan['token'],
            'fecha_desembolso' => $plan['contrato']['fecha_desembolso'],
        ])->assertRedirect();

        $receivable = Receivable::query()->firstOrFail();
        $this->assertSame(3, $receivable->installments()->count());
        $this->assertEqualsWithDelta(
            300.01,
            (float) $receivable->installments()->sum('capital'),
            0.001,
        );
    }

    #[Test]
    public function the_same_plan_cannot_be_imported_twice(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('receivables.import.preview'), [
            'tipo' => ClientType::Natural->value,
            'archivo' => $this->uploadedWorkbook(),
        ])->assertOk();

        $plan = $this->app['session']->get('receivables.import');

        $this->actingAs($admin)->post(route('receivables.import.store'), [
            'token' => $plan['token'],
            'fecha_desembolso' => $plan['contrato']['fecha_desembolso'],
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('receivables.import.preview'), [
            'tipo' => ClientType::Natural->value,
            'archivo' => $this->uploadedWorkbook(),
        ])->assertOk();

        $repetido = $this->app['session']->get('receivables.import');
        $this->assertNotNull($repetido['duplicado']);
        $this->assertFalse($repetido['puede_importar']);

        $this->actingAs($admin)->post(route('receivables.import.store'), [
            'token' => $repetido['token'],
        ])->assertRedirect(route('receivables.import.create'))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('receivables', 1);
    }

    #[Test]
    public function an_expired_preview_cannot_be_confirmed(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('receivables.import.preview'), [
            'tipo' => ClientType::Natural->value,
            'archivo' => $this->uploadedWorkbook(),
        ])->assertOk();

        $plan = $this->app['session']->get('receivables.import');
        $plan['created_at'] = now()->subHour()->toIso8601String();
        $this->app['session']->put('receivables.import', $plan);

        $this->actingAs($admin)->post(route('receivables.import.store'), [
            'token' => $plan['token'],
        ])->assertRedirect(route('receivables.import.create'))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('receivables', 0);
    }

    #[Test]
    public function a_wrong_token_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('receivables.import.store'), [
            'token' => Str::random(40),
        ])->assertRedirect(route('receivables.import.create'))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('receivables', 0);
    }

    #[Test]
    public function an_invalid_file_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('receivables.import.preview'), [
            'tipo' => ClientType::Natural->value,
            'archivo' => UploadedFile::fake()->create('plan.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('archivo');
    }

    #[Test]
    public function a_workbook_without_the_schedule_table_reports_an_error(): void
    {
        $admin = User::factory()->admin()->create();
        $archivo = $this->uploadedWorkbook(['con_tabla' => false]);

        $preview = $this->actingAs($admin)->post(route('receivables.import.preview'), [
            'tipo' => ClientType::Natural->value,
            'archivo' => $archivo,
        ]);

        $preview->assertOk();
        $preview->assertSee('No se encontró la tabla de cuotas');

        $plan = $this->app['session']->get('receivables.import');
        $this->assertFalse($plan['puede_importar']);
        $this->assertDatabaseCount('receivables', 0);
    }

    #[Test]
    public function the_import_form_lets_the_user_choose_the_client_type(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('receivables.import.create'))
            ->assertOk()
            ->assertSee('Tipo de cliente')
            ->assertSee('Persona natural')
            ->assertSee('Persona jurídica')
            ->assertSee('Descargar plantilla');
    }

    #[Test]
    public function consulta_users_cannot_import_plans(): void
    {
        $consulta = User::factory()->create();

        $this->actingAs($consulta)
            ->get(route('receivables.import.create'))
            ->assertForbidden();

        $this->actingAs($consulta)
            ->post(route('receivables.import.preview'), [
                'tipo' => ClientType::Natural->value,
                'archivo' => $this->uploadedWorkbook(),
            ])
            ->assertForbidden();
    }

    #[Test]
    public function guests_are_redirected_to_login(): void
    {
        $this->get(route('receivables.import.create'))->assertRedirect(route('login'));
    }

    #[Test]
    public function the_downloaded_template_can_be_parsed_back(): void
    {
        $admin = User::factory()->admin()->create();

        $contenido = $this->actingAs($admin)
            ->get(route('receivables.import.template'))
            ->streamedContent();

        $directorio = storage_path('framework/testing/template-'.Str::random(8));
        mkdir($directorio, 0777, true);
        $path = $directorio.DIRECTORY_SEPARATOR.'plantilla.xlsx';
        file_put_contents($path, $contenido);
        $this->temporales[] = $path;

        $parsed = (new ReceivablePlanParser)->parse($path);

        $this->assertCount(12, $parsed['rows']);
        $this->assertEqualsWithDelta(1000, $parsed['totales']['capital'], 0.01);
        $this->assertSame(2, $parsed['totales']['pagadas']);
        $this->assertSame('2026-01-15', $parsed['rows'][0]['fecha_vencimiento']);
        $this->assertNotContains('Fila 29: la fecha de pago no es válida.', $parsed['errors']);
        $this->assertSame([], array_values(array_filter(
            $parsed['errors'],
            fn (string $error) => str_contains($error, 'fecha de pago no es válida')
        )));
    }

    #[Test]
    public function the_template_is_downloaded_as_an_excel_file(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('receivables.import.template'));

        $response->assertOk();
        $response->assertHeader(
            'content-type',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );
        $this->assertStringContainsString('plantilla-plan-pagos-clientes.xlsx', (string) $response->headers->get('content-disposition'));
        $this->assertNotSame('', $response->streamedContent());
    }

    /**
     * @param  array<string, mixed>  $opciones
     */
    private function uploadedWorkbook(array $opciones = []): UploadedFile
    {
        return new UploadedFile(
            $this->workbook($opciones),
            'plan-de-pagos.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true,
        );
    }

    /**
     * @param  array<string, mixed>  $opciones
     */
    private function workbook(array $opciones = []): string
    {
        $opciones = array_merge([
            'nombre' => 'Persona de Prueba',
            'dui' => '01234567-8',
            'nit' => null,
            'nrc' => null,
            'representante' => null,
            'concepto' => 'Préstamo personal',
            'fecha_desembolso' => '2026-01-10',
            'tasa' => 0.08,
            'plazo' => 3,
            'monto' => 300,
            'hojas' => 1,
            'con_tabla' => true,
            'nota_debajo' => null,
            'rows' => [
                ['fecha' => '2026-01-15', 'numero' => 1, 'monto' => 100, 'interes' => 2, 'capital' => 98, 'saldo' => 202, 'extra' => 0, 'estatus' => 'PAGADO'],
                ['fecha' => '2026-02-15', 'numero' => 2, 'monto' => 100, 'interes' => 1.35, 'capital' => 98.65, 'saldo' => 103.35, 'extra' => 0, 'estatus' => ''],
                ['fecha' => '2026-03-15', 'numero' => 3, 'monto' => 104.04, 'interes' => 0.69, 'capital' => 103.35, 'saldo' => 0, 'extra' => 0, 'estatus' => ''],
            ],
        ], $opciones);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Plan de pagos');

        $sheet->setCellValue('B1', 'PLAN DE PAGO');
        $sheet->setCellValue('B2', 'NOMBRE:');
        $sheet->setCellValue('C2', $opciones['nombre']);
        $sheet->setCellValue('B3', 'EN CONCEPTO DE:');
        $sheet->setCellValue('C3', $opciones['concepto']);

        if (filled($opciones['dui'])) {
            $sheet->setCellValue('B4', 'DUI:');
            $sheet->setCellValue('C4', $opciones['dui']);
        }

        if (filled($opciones['nit'])) {
            $sheet->setCellValue('B5', 'NIT:');
            $sheet->setCellValue('C5', $opciones['nit']);
        }

        if (filled($opciones['nrc'])) {
            $sheet->setCellValue('B6', 'NRC:');
            $sheet->setCellValue('C6', $opciones['nrc']);
        }

        if (filled($opciones['representante'])) {
            $sheet->setCellValue('B7', 'REPRESENTANTE LEGAL:');
            $sheet->setCellValue('C7', $opciones['representante']);
        }

        if (filled($opciones['fecha_desembolso'])) {
            $sheet->setCellValue('B8', 'FECHA DE DESEMBOLSO:');
            $sheet->setCellValue('C8', Carbon::parse($opciones['fecha_desembolso'])->startOfDay());
            $sheet->getStyle('C8')->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        }

        $sheet->setCellValue('B10', 'Tasa de interés (año)');
        $sheet->setCellValue('E10', $opciones['tasa']);
        $sheet->setCellValue('B11', 'Tiempo (meses)');
        $sheet->setCellValue('E11', $opciones['plazo']);
        $sheet->setCellValue('B12', 'Monto del préstamo');
        $sheet->setCellValue('E12', $opciones['monto']);

        if ($opciones['con_tabla']) {
            $sheet->fromArray([
                ['Fecha de pago', 'No. Cuota', 'Valor de cuota', 'Interés pagado', 'Capital abonado', 'Capital pendiente', 'Abono Extraord.', 'Estatus'],
            ], null, 'B14');

            $fila = 15;

            foreach ($opciones['rows'] as $indice => $row) {
                $fecha = Carbon::parse($row['fecha'])->startOfDay();

                // La primera fecha se escribe como fórmula para comprobar que
                // el parser lee valores calculados y no el texto de la fórmula.
                if ($indice === 0) {
                    $sheet->setCellValue('B'.$fila, '=DATE(2026,1,15)');
                } else {
                    $sheet->setCellValue('B'.$fila, ExcelDate::PHPToExcel($fecha));
                }

                $sheet->getStyle('B'.$fila)->getNumberFormat()->setFormatCode('dd/mm/yyyy');

                $sheet->setCellValue('C'.$fila, $row['numero']);
                $sheet->setCellValue('D'.$fila, $indice === 0 ? '=50+50' : $row['monto']);
                $sheet->setCellValue('E'.$fila, $row['interes']);
                $sheet->setCellValue('F'.$fila, $row['capital']);
                $sheet->setCellValue('G'.$fila, $row['saldo']);
                $sheet->setCellValue('H'.$fila, $row['extra']);
                $sheet->setCellValue('I'.$fila, $row['estatus']);

                $fila++;
            }

            if (filled($opciones['nota_debajo'])) {
                $sheet->setCellValue('B'.$fila, $opciones['nota_debajo']);
            }
        }

        if ($opciones['hojas'] > 1) {
            $otra = $spreadsheet->createSheet();
            $otra->setTitle('Otra hoja');
            $otra->setCellValue('A1', 'Ignorada');
        }

        $directorio = storage_path('framework/testing/import-'.Str::random(8));
        mkdir($directorio, 0777, true);
        $path = $directorio.DIRECTORY_SEPARATOR.'plan.xlsx';

        (new Xlsx($spreadsheet))->save($path);

        $this->temporales[] = $path;

        return $path;
    }
}
