<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\SupplierType;
use App\Models\Payable;
use App\Models\PayablePayment;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PayableInvoiceStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class PayableInvoiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(PayableInvoiceStorage::DISK);
    }

    #[Test]
    public function a_payment_can_be_registered_with_an_invoice_pdf(): void
    {
        $admin = User::factory()->admin()->create();
        $payable = $this->createPayable($this->createSupplier());

        $this->actingAs($admin)->post(route('payable-payments.store', $payable), [
            'monto' => 100,
            'concepto' => 'Pago con factura',
            'fecha_pago' => now()->toDateString(),
            'factura' => $this->pdf('factura-diciembre.pdf'),
        ])->assertRedirect(route('payables.show', $payable));

        $pago = $payable->payments()->firstOrFail();

        $this->assertTrue($pago->tieneFactura());
        $this->assertSame('factura-diciembre.pdf', $pago->factura_nombre);
        $this->assertNotNull($pago->factura_subida_en);
        $this->assertGreaterThan(0, (int) $pago->factura_tamano);
        $this->assertStringContainsString('/'.$this->slugCode($payable).'/', $pago->factura_ruta);
        Storage::disk(PayableInvoiceStorage::DISK)->assertExists($pago->factura_ruta);

        $this->actingAs($admin)->get(route('payables.show', $payable))
            ->assertOk()
            ->assertSee('Ver factura');
    }

    #[Test]
    public function a_payment_without_an_invoice_leaves_the_columns_empty(): void
    {
        $admin = User::factory()->admin()->create();
        $payable = $this->createPayable($this->createSupplier());

        $this->actingAs($admin)->post(route('payable-payments.store', $payable), [
            'monto' => 100,
            'concepto' => 'Pago sin factura',
            'fecha_pago' => now()->toDateString(),
        ])->assertRedirect(route('payables.show', $payable));

        $pago = $payable->payments()->firstOrFail();

        $this->assertFalse($pago->tieneFactura());
        $this->assertNull($pago->factura_ruta);
        $this->assertNull($pago->factura_nombre);
        $this->assertNull($pago->factura_tamano);
        $this->assertNull($pago->factura_subida_en);
    }

    #[Test]
    public function a_non_pdf_invoice_is_rejected_and_no_payment_is_created(): void
    {
        $admin = User::factory()->admin()->create();
        $payable = $this->createPayable($this->createSupplier());

        $this->actingAs($admin)->post(route('payable-payments.store', $payable), [
            'monto' => 100,
            'concepto' => 'Pago con archivo inválido',
            'fecha_pago' => now()->toDateString(),
            'factura' => UploadedFile::fake()->create('nota.txt', 10, 'text/plain'),
        ])->assertSessionHasErrors(['factura' => 'La factura debe ser un archivo PDF.']);

        $this->assertDatabaseCount('payable_payments', 0);
    }

    #[Test]
    public function an_invoice_larger_than_ten_megabytes_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();
        $payable = $this->createPayable($this->createSupplier());

        $this->actingAs($admin)->post(route('payable-payments.store', $payable), [
            'monto' => 100,
            'concepto' => 'Pago con factura enorme',
            'fecha_pago' => now()->toDateString(),
            'factura' => UploadedFile::fake()->create('factura-grande.pdf', 10241, 'application/pdf'),
        ])->assertSessionHasErrors(['factura' => 'La factura no puede superar los 10 MB.']);

        $this->assertDatabaseCount('payable_payments', 0);
    }

    #[Test]
    public function an_invoice_can_be_attached_after_the_payment_is_registered(): void
    {
        $admin = User::factory()->admin()->create();
        $payable = $this->createPayable($this->createSupplier());
        $pago = $this->createPayment($payable);

        $this->assertFalse($pago->tieneFactura());

        $this->actingAs($admin)->post(route('payable-payments.factura.store', $pago), [
            'factura' => $this->pdf('factura-adjunta.pdf'),
        ])->assertRedirect(route('payables.show', $payable))
            ->assertSessionHas('success', 'Factura adjuntada correctamente.');

        $pago->refresh();

        $this->assertTrue($pago->tieneFactura());
        $this->assertSame('factura-adjunta.pdf', $pago->factura_nombre);
        Storage::disk(PayableInvoiceStorage::DISK)->assertExists($pago->factura_ruta);
    }

    #[Test]
    public function an_existing_invoice_can_be_replaced(): void
    {
        $admin = User::factory()->admin()->create();
        $payable = $this->createPayable($this->createSupplier());
        $pago = $this->createPayment($payable);

        $this->actingAs($admin)->post(route('payable-payments.factura.store', $pago), [
            'factura' => $this->pdf('factura-original.pdf'),
        ])->assertRedirect();

        $rutaOriginal = $pago->fresh()->factura_ruta;

        $this->actingAs($admin)->post(route('payable-payments.factura.store', $pago), [
            'factura' => $this->pdf('factura-reemplazo.pdf'),
        ])->assertRedirect()
            ->assertSessionHas('success', 'Factura reemplazada correctamente.');

        $pago->refresh();

        $this->assertSame('factura-reemplazo.pdf', $pago->factura_nombre);
        $this->assertNotSame($rutaOriginal, $pago->factura_ruta);
        Storage::disk(PayableInvoiceStorage::DISK)->assertMissing($rutaOriginal);
        Storage::disk(PayableInvoiceStorage::DISK)->assertExists($pago->factura_ruta);
    }

    #[Test]
    public function an_invoice_can_be_removed_from_the_payment(): void
    {
        $admin = User::factory()->admin()->create();
        $payable = $this->createPayable($this->createSupplier());
        $pago = $this->createPayment($payable);

        $this->actingAs($admin)->post(route('payable-payments.factura.store', $pago), [
            'factura' => $this->pdf(),
        ])->assertRedirect();

        $ruta = $pago->fresh()->factura_ruta;

        $this->actingAs($admin)->delete(route('payable-payments.factura.destroy', $pago))
            ->assertRedirect(route('payables.show', $payable))
            ->assertSessionHas('success', 'Factura eliminada del pago.');

        $pago->refresh();

        $this->assertFalse($pago->tieneFactura());
        $this->assertNull($pago->factura_ruta);
        Storage::disk(PayableInvoiceStorage::DISK)->assertMissing($ruta);
    }

    #[Test]
    public function admin_operator_and_consultation_users_can_view_the_invoice(): void
    {
        $admin = User::factory()->admin()->create();
        $payable = $this->createPayable($this->createSupplier());
        $pago = $this->createPayment($payable);

        $this->actingAs($admin)->post(route('payable-payments.factura.store', $pago), [
            'factura' => $this->pdf(),
        ])->assertRedirect();

        foreach ([
            User::factory()->admin()->create(),
            User::factory()->operador()->create(),
            User::factory()->create(),
        ] as $user) {
            $this->actingAs($user)->get(route('payable-payments.factura.show', $pago))
                ->assertOk()
                ->assertHeader('content-type', 'application/pdf');
        }
    }

    #[Test]
    public function guests_cannot_view_the_invoice(): void
    {
        $payable = $this->createPayable($this->createSupplier());
        $pago = $this->createPayment($payable);

        $this->get(route('payable-payments.factura.show', $pago))
            ->assertRedirect(route('login'));
    }

    #[Test]
    public function a_missing_physical_invoice_is_reported_without_an_error(): void
    {
        $admin = User::factory()->admin()->create();
        $payable = $this->createPayable($this->createSupplier());
        $pago = $this->createPayment($payable);

        $this->actingAs($admin)->post(route('payable-payments.factura.store', $pago), [
            'factura' => $this->pdf(),
        ])->assertRedirect();

        Storage::disk(PayableInvoiceStorage::DISK)->delete($pago->fresh()->factura_ruta);

        $this->actingAs($admin)->get(route('payable-payments.factura.show', $pago))
            ->assertRedirect(route('payables.show', $payable))
            ->assertSessionHas('error', 'La factura no está disponible.');
    }

    #[Test]
    public function deleting_a_payment_deletes_its_invoice_file(): void
    {
        $admin = User::factory()->admin()->create();
        $payable = $this->createPayable($this->createSupplier());
        $pago = $this->createPayment($payable);

        $this->actingAs($admin)->post(route('payable-payments.factura.store', $pago), [
            'factura' => $this->pdf(),
        ])->assertRedirect();

        $ruta = $pago->fresh()->factura_ruta;

        $this->actingAs($admin)->delete(route('payable-payments.destroy', $pago))
            ->assertRedirect(route('payables.show', $payable));

        $this->assertDatabaseMissing('payable_payments', ['id' => $pago->id]);
        Storage::disk(PayableInvoiceStorage::DISK)->assertMissing($ruta);
    }

    #[Test]
    public function the_payment_is_kept_when_the_invoice_cannot_be_stored(): void
    {
        $admin = User::factory()->admin()->create();
        $payable = $this->createPayable($this->createSupplier());

        $this->mock(PayableInvoiceStorage::class, function ($mock) {
            $mock->shouldReceive('attach')->once()->andThrow(new RuntimeException('Disco sin espacio'));
        });

        $this->actingAs($admin)->post(route('payable-payments.store', $payable), [
            'monto' => 100,
            'concepto' => 'Pago que conserva su registro',
            'fecha_pago' => now()->toDateString(),
            'factura' => $this->pdf(),
        ])->assertRedirect(route('payables.show', $payable))
            ->assertSessionHas('warning', 'El pago se registró, pero la factura no se pudo guardar. Puedes adjuntarla desde el historial.');

        $pago = $payable->payments()->firstOrFail();

        $this->assertFalse($pago->tieneFactura());
        $this->assertSame(1, $payable->payments()->count());
    }

    #[Test]
    public function consultation_users_cannot_attach_or_remove_invoices(): void
    {
        $consulta = User::factory()->create();
        $payable = $this->createPayable($this->createSupplier());
        $pago = $this->createPayment($payable);

        $this->actingAs($consulta)->post(route('payable-payments.factura.store', $pago), [
            'factura' => $this->pdf(),
        ])->assertForbidden();

        $this->actingAs($consulta)->delete(route('payable-payments.factura.destroy', $pago))
            ->assertForbidden();

        $this->assertFalse($pago->fresh()->tieneFactura());
    }

    #[Test]
    public function the_invoice_columns_accept_only_pdf_uploads_when_attaching_later(): void
    {
        $admin = User::factory()->admin()->create();
        $payable = $this->createPayable($this->createSupplier());
        $pago = $this->createPayment($payable);

        $this->actingAs($admin)->post(route('payable-payments.factura.store', $pago), [
            'factura' => UploadedFile::fake()->create('imagen.png', 10, 'image/png'),
        ])->assertSessionHasErrors(['factura' => 'La factura debe ser un archivo PDF.']);

        $this->assertFalse($pago->fresh()->tieneFactura());
    }

    #[Test]
    public function the_global_payments_list_shows_the_invoice_link(): void
    {
        $admin = User::factory()->admin()->create();
        $payable = $this->createPayable($this->createSupplier());
        $pago = $this->createPayment($payable);

        $this->actingAs($admin)->post(route('payable-payments.factura.store', $pago), [
            'factura' => $this->pdf(),
        ])->assertRedirect();

        $this->actingAs($admin)->get(route('payable-payments.index'))
            ->assertOk()
            ->assertSee('Factura')
            ->assertSee('Ver');
    }

    private function createSupplier(): Supplier
    {
        return Supplier::create([
            'tipo' => SupplierType::Juridica,
            'nombre' => 'Proveedor de Facturas',
            'nit' => '0615-111111-111-1',
            'nrc' => '123456-7',
            'representante_legal' => 'Representante de Prueba',
            'activo' => true,
        ]);
    }

    private function createPayable(Supplier $supplier, float $monto = 500): Payable
    {
        return Payable::create([
            'codigo' => 'CP-'.now()->year.'-'.str_pad((string) (Payable::count() + 1), 4, '0', STR_PAD_LEFT),
            'supplier_id' => $supplier->id,
            'concepto' => 'Obligación con factura',
            'monto' => $monto,
            'fecha_emision' => now()->toDateString(),
            'fecha_vencimiento' => now()->addDays(15)->toDateString(),
            'fecha_primer_pago' => now()->addDays(15)->toDateString(),
        ]);
    }

    private function createPayment(Payable $payable, float $monto = 100): PayablePayment
    {
        return $payable->payments()->create([
            'fecha_pago' => now()->toDateString(),
            'monto' => $monto,
            'concepto' => 'Pago de prueba',
            'es_prima' => false,
            'metodo' => PaymentMethod::Efectivo->value,
        ]);
    }

    private function pdf(string $name = 'factura.pdf', int $kilobytes = 120): UploadedFile
    {
        return UploadedFile::fake()->create($name, $kilobytes, 'application/pdf');
    }

    private function slugCode(Payable $payable): string
    {
        return (string) str($payable->codigo)->slug();
    }
}
