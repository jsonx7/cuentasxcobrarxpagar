<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\ReceivableModality;
use App\Enums\ReceivableStatus;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Installment;
use App\Models\Payment;
use App\Models\Receivable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReceivablePaymentImportTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, string> */
    private array $temporales = [];

    protected function tearDown(): void
    {
        foreach ($this->temporales as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }

        parent::tearDown();
    }

    #[Test]
    public function template_exports_only_pending_due_installments_in_range_and_excludes_irregular(): void
    {
        $admin = User::factory()->admin()->create();
        $receivable = $this->createPlanReceivable(['monto' => 300, 'total_a_pagar' => 300]);

        $inRange = $this->createInstallment($receivable, 1, '2026-05-10', 100);
        $this->createInstallment($receivable, 2, '2026-05-15', 100, 100);
        $this->createInstallment($receivable, 3, '2026-07-10', 100);

        $irregular = $this->createPlanReceivable([
            'modalidad' => ReceivableModality::Irregular,
            'monto' => 500,
            'total_a_pagar' => 500,
            'cuota' => 500,
            'plazo' => 1,
        ]);
        $this->createInstallment($irregular, 1, '2026-05-12', 500);

        $canceled = $this->createPlanReceivable([
            'estado' => ReceivableStatus::Cancelado,
            'monto' => 100,
            'total_a_pagar' => 100,
        ]);
        $this->createInstallment($canceled, 1, '2026-05-11', 100);

        $preview = $this->actingAs($admin)->get(route('payments.import.create', [
            'desde' => '2026-05-01',
            'hasta' => '2026-05-31',
        ]));

        $preview->assertOk()
            ->assertSee('Filtrar listado')
            ->assertSee('Listado previo a exportar');

        $previewRows = $preview->viewData('previewRows');
        $this->assertCount(1, $previewRows);
        $this->assertSame($inRange->id, $previewRows[0]['cuota_id']);
        $this->assertSame(100.0, $previewRows[0]['saldo_cuota']);
        $this->assertSame(100.0, $preview->viewData('previewTotal'));

        $response = $this->actingAs($admin)->get(route('payments.import.template', [
            'desde' => '2026-05-01',
            'hasta' => '2026-05-31',
        ]));

        $response->assertOk();
        $response->assertDownload();

        $path = tempnam(sys_get_temp_dir(), 'abonos').'.xlsx';
        file_put_contents($path, $response->streamedContent());
        $this->temporales[] = $path;

        $sheet = IOFactory::load($path)->getActiveSheet();

        $this->assertSame('Cuota ID', $sheet->getCell('A1')->getValue());
        $this->assertSame('Saldo pendiente', $sheet->getCell('G1')->getValue());
        $this->assertSame($inRange->id, (int) $sheet->getCell('A2')->getCalculatedValue());
        $this->assertSame($receivable->codigo, $sheet->getCell('B2')->getCalculatedValue());
        $this->assertSame(100.0, (float) $sheet->getCell('G2')->getCalculatedValue());
        $this->assertNull($sheet->getCell('A3')->getValue());
    }

    #[Test]
    public function template_and_preview_can_be_filtered_by_client(): void
    {
        $admin = User::factory()->admin()->create();
        $clientA = Client::factory()->create(['nombre' => 'Cliente A']);
        $clientB = Client::factory()->create(['nombre' => 'Cliente B']);

        $receivableA = $this->createPlanReceivable(['client_id' => $clientA->id, 'monto' => 100, 'total_a_pagar' => 100]);
        $receivableB = $this->createPlanReceivable(['client_id' => $clientB->id, 'monto' => 100, 'total_a_pagar' => 100]);

        $cuotaA = $this->createInstallment($receivableA, 1, '2026-05-10', 100);
        $this->createInstallment($receivableB, 1, '2026-05-10', 100);

        $preview = $this->actingAs($admin)->get(route('payments.import.create', [
            'desde' => '2026-05-01',
            'hasta' => '2026-05-31',
            'q' => 'Cliente A',
        ]));

        $preview->assertOk()
            ->assertSee('Cliente A');

        $previewRows = $preview->viewData('previewRows');
        $this->assertCount(1, $previewRows);
        $this->assertSame($cuotaA->id, $previewRows[0]['cuota_id']);
        $this->assertSame($clientA->nombre, $previewRows[0]['cliente']);

        $response = $this->actingAs($admin)->get(route('payments.import.template', [
            'desde' => '2026-05-01',
            'hasta' => '2026-05-31',
            'q' => 'Cliente A',
        ]));

        $response->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'abonos-cliente').'.xlsx';
        file_put_contents($path, $response->streamedContent());
        $this->temporales[] = $path;

        $sheet = IOFactory::load($path)->getActiveSheet();
        $this->assertSame($cuotaA->id, (int) $sheet->getCell('A2')->getCalculatedValue());
        $this->assertSame($clientA->nombre, $sheet->getCell('C2')->getCalculatedValue());
        $this->assertNull($sheet->getCell('A3')->getValue());
    }

    #[Test]
    public function template_and_preview_can_be_filtered_by_contract_code(): void
    {
        $admin = User::factory()->admin()->create();

        $receivableA = $this->createPlanReceivable([
            'codigo' => 'CR-2026-0101',
            'monto' => 100,
            'total_a_pagar' => 100,
        ]);
        $receivableB = $this->createPlanReceivable([
            'codigo' => 'CR-2026-0202',
            'monto' => 100,
            'total_a_pagar' => 100,
        ]);

        $cuotaA = $this->createInstallment($receivableA, 1, '2026-05-10', 100);
        $this->createInstallment($receivableB, 1, '2026-05-10', 100);

        $preview = $this->actingAs($admin)->get(route('payments.import.create', [
            'desde' => '2026-05-01',
            'hasta' => '2026-05-31',
            'q' => 'CR-2026-0101',
        ]));

        $preview->assertOk()
            ->assertSee('CR-2026-0101');

        $previewRows = $preview->viewData('previewRows');
        $this->assertCount(1, $previewRows);
        $this->assertSame($cuotaA->id, $previewRows[0]['cuota_id']);
        $this->assertSame('CR-2026-0101', $previewRows[0]['contrato_codigo']);

        $response = $this->actingAs($admin)->get(route('payments.import.template', [
            'desde' => '2026-05-01',
            'hasta' => '2026-05-31',
            'q' => 'CR-2026-0101',
        ]));

        $response->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'abonos-contrato').'.xlsx';
        file_put_contents($path, $response->streamedContent());
        $this->temporales[] = $path;

        $sheet = IOFactory::load($path)->getActiveSheet();
        $this->assertSame($cuotaA->id, (int) $sheet->getCell('A2')->getCalculatedValue());
        $this->assertSame('CR-2026-0101', $sheet->getCell('B2')->getCalculatedValue());
        $this->assertNull($sheet->getCell('A3')->getValue());
    }

    #[Test]
    public function valid_rows_are_imported_and_invalid_rows_are_reported(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('payments.index'))->assertSee('Importar abonos');

        $receivable = $this->createPlanReceivable(['monto' => 300, 'total_a_pagar' => 300]);
        $cuota1 = $this->createInstallment($receivable, 1, '2026-05-10', 100);
        $cuota2 = $this->createInstallment($receivable, 2, '2026-06-10', 100);

        $archivo = $this->uploadedPaymentsWorkbook([
            [$cuota1->id, '2026-05-20', 50, 'efectivo', 'REF-1', 'ok'],
            [$cuota2->id, '2026-06-11', 999, 'efectivo', '', 'excede'],
            [999999, '2026-05-20', 10, 'efectivo', '', 'no existe'],
            [$cuota1->id, '', '', '', '', ''],
        ]);

        $preview = $this->actingAs($admin)->post(route('payments.import.preview'), [
            'archivo' => $archivo,
        ]);

        $preview->assertOk();
        $preview->assertViewIs('payments.import-preview');
        $plan = $preview->viewData('plan');
        $this->assertSame(1, $plan['totales']['validas']);
        $this->assertSame(2, $plan['totales']['invalidas']);
        $errores = collect($plan['rows'])->pluck('errors')->flatten()->implode(' ');
        $this->assertStringContainsString('saldo pendiente del contrato', $errores);

        $response = $this->actingAs($admin)->post(route('payments.import.store'), [
            'token' => $plan['token'],
        ]);

        $response->assertRedirect(route('payments.index'));
        $response->assertSessionHas('success');
        $response->assertSessionHas('import_failures');

        $this->assertDatabaseCount('payments', 1);
        $payment = Payment::query()->firstOrFail();
        $this->assertSame($receivable->id, $payment->receivable_id);
        $this->assertSame('50.00', $payment->monto);
        $this->assertSame('0.00', $payment->monto_mora);
        $this->assertSame(PaymentMethod::Efectivo, $payment->metodo);
        $this->assertSame('REF-1', $payment->referencia);

        $this->assertSame('50.00', $cuota1->fresh()->monto_pagado);
        $this->assertSame('0.00', $cuota2->fresh()->monto_pagado);
        $this->assertCount(2, session('import_failures'));
    }

    #[Test]
    public function payment_larger_than_installment_balance_is_applied_to_next_installment(): void
    {
        $admin = User::factory()->admin()->create();

        $receivable = $this->createPlanReceivable(['monto' => 300, 'total_a_pagar' => 300]);
        $cuota1 = $this->createInstallment($receivable, 1, '2026-05-10', 100);
        $cuota2 = $this->createInstallment($receivable, 2, '2026-06-10', 100);
        $cuota3 = $this->createInstallment($receivable, 3, '2026-07-10', 100);

        $archivo = $this->uploadedPaymentsWorkbook([
            [$cuota1->id, '2026-05-20', 150, 'efectivo', 'REF-EXCEDENTE', ''],
        ]);

        $preview = $this->actingAs($admin)->post(route('payments.import.preview'), ['archivo' => $archivo]);
        $preview->assertOk();

        $plan = $preview->viewData('plan');
        $this->assertSame(1, $plan['totales']['validas']);
        $this->assertSame(0, $plan['totales']['invalidas']);

        $response = $this->actingAs($admin)->post(route('payments.import.store'), [
            'token' => $plan['token'],
        ]);

        $response->assertRedirect(route('payments.index'));
        $response->assertSessionHas('success');
        $response->assertSessionMissing('import_failures');

        $payment = Payment::query()->firstOrFail();
        $this->assertSame('150.00', $payment->monto);
        $this->assertSame(
            [100.0, 50.0],
            $payment->allocations()->where('tipo', 'cuota')->orderBy('installment_id')->pluck('monto')->map(fn ($monto) => (float) $monto)->all()
        );

        $this->assertSame('100.00', $cuota1->fresh()->monto_pagado);
        $this->assertSame('50.00', $cuota2->fresh()->monto_pagado);
        $this->assertSame('0.00', $cuota3->fresh()->monto_pagado);
    }

    #[Test]
    public function imported_rows_cannot_exceed_the_contract_balance_in_total(): void
    {
        $admin = User::factory()->admin()->create();

        $receivable = $this->createPlanReceivable(['monto' => 300, 'total_a_pagar' => 300]);
        $cuota1 = $this->createInstallment($receivable, 1, '2026-05-10', 100);
        $cuota2 = $this->createInstallment($receivable, 2, '2026-06-10', 100);

        $archivo = $this->uploadedPaymentsWorkbook([
            [$cuota1->id, '2026-05-20', 150, 'efectivo', '', ''],
            [$cuota2->id, '2026-06-11', 200, 'efectivo', '', ''],
        ]);

        $preview = $this->actingAs($admin)->post(route('payments.import.preview'), ['archivo' => $archivo]);
        $preview->assertOk();

        $plan = $preview->viewData('plan');
        $this->assertSame(1, $plan['totales']['validas']);
        $this->assertSame(1, $plan['totales']['invalidas']);
        $errores = collect($plan['rows'])->pluck('errors')->flatten()->implode(' ');
        $this->assertStringContainsString('saldo pendiente disponible del contrato', $errores);
    }

    #[Test]
    public function it_rejects_irregular_and_canceled_contract_rows(): void
    {
        $admin = User::factory()->admin()->create();

        $irregular = $this->createPlanReceivable([
            'modalidad' => ReceivableModality::Irregular,
            'monto' => 100,
            'total_a_pagar' => 100,
            'cuota' => 100,
            'plazo' => 1,
        ]);
        $cuotaIrregular = $this->createInstallment($irregular, 1, '2026-05-10', 100);

        $canceled = $this->createPlanReceivable([
            'estado' => ReceivableStatus::Cancelado,
            'monto' => 100,
            'total_a_pagar' => 100,
        ]);
        $cuotaCancelada = $this->createInstallment($canceled, 1, '2026-05-10', 100);

        $archivo = $this->uploadedPaymentsWorkbook([
            [$cuotaIrregular->id, '2026-05-20', 10, 'efectivo', '', ''],
            [$cuotaCancelada->id, '2026-05-20', 10, 'efectivo', '', ''],
        ]);

        $preview = $this->actingAs($admin)->post(route('payments.import.preview'), ['archivo' => $archivo]);
        $preview->assertOk();
        $plan = $preview->viewData('plan');

        $this->assertSame(0, $plan['totales']['validas']);
        $this->assertSame(2, $plan['totales']['invalidas']);
        $errors = collect($plan['rows'])->pluck('errors')->flatten()->implode(' ');
        $this->assertStringContainsString('Pagos Flexibles', $errors);
        $this->assertStringContainsString('cancelado', $errors);
    }

    #[Test]
    public function consulta_cannot_access_payment_import(): void
    {
        $consulta = User::factory()->create(['role' => UserRole::Consulta]);

        $this->actingAs($consulta)->get(route('payments.index'))
            ->assertOk()
            ->assertDontSee('Importar abonos');
        $this->actingAs($consulta)->get(route('payments.import.create'))->assertForbidden();
        $this->actingAs($consulta)->get(route('payments.import.template'))->assertForbidden();
        $this->actingAs($consulta)->post(route('payments.import.preview'))->assertForbidden();
        $this->actingAs($consulta)->post(route('payments.import.store'))->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createPlanReceivable(array $overrides = []): Receivable
    {
        return Receivable::factory()->create(array_merge([
            'modalidad' => ReceivableModality::Plan,
            'estado' => ReceivableStatus::Activo,
            'monto' => 1000,
            'total_a_pagar' => 1000,
        ], $overrides));
    }

    private function createInstallment(
        Receivable $receivable,
        int $numero,
        string $fechaVencimiento,
        float $monto,
        float $montoPagado = 0,
    ): Installment {
        return Installment::create([
            'receivable_id' => $receivable->id,
            'numero' => $numero,
            'fecha_vencimiento' => $fechaVencimiento,
            'monto' => $monto,
            'interes' => 0,
            'capital' => $monto,
            'saldo_pendiente' => $monto - $montoPagado,
            'monto_pagado' => $montoPagado,
            'mora_pagada' => 0,
        ]);
    }

    /**
     * @param  array<int, array{0:int,1:string,2:float|int|string|null,3:string,4:string,5:string}>  $rows
     */
    private function uploadedPaymentsWorkbook(array $rows): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['Cuota ID', 'Contrato', 'Cliente', 'Documento', 'No. cuota', 'Fecha vencimiento', 'Saldo cuota', 'Fecha pago', 'Monto abono', 'Metodo', 'Referencia', 'Notas'],
        ], null, 'A1');

        $r = 2;
        foreach ($rows as $row) {
            $sheet->setCellValue('A'.$r, $row[0]);
            $sheet->setCellValue('H'.$r, $row[1]);
            $sheet->setCellValue('I'.$r, $row[2]);
            $sheet->setCellValue('J'.$r, $row[3]);
            $sheet->setCellValue('K'.$r, $row[4]);
            $sheet->setCellValue('L'.$r, $row[5]);
            $r++;
        }

        $path = tempnam(sys_get_temp_dir(), 'pagos').'.xlsx';
        $this->temporales[] = $path;
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return new UploadedFile(
            $path,
            'abonos.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true,
        );
    }
}
