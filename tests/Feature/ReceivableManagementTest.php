<?php

namespace Tests\Feature;

use App\Enums\PaymentFrequency;
use App\Enums\PaymentMethod;
use App\Enums\ReceivableModality;
use App\Enums\ReceivablePlanType;
use App\Enums\ReceivableStatus;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Installment;
use App\Models\Payment;
use App\Models\Receivable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReceivableManagementTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function guests_are_redirected_to_the_login_screen(): void
    {
        $this->get(route('receivables.index'))->assertRedirect(route('login'));
        $this->get(route('receivables.create'))->assertRedirect(route('login'));
    }

    #[Test]
    public function an_admin_can_create_a_receivable_and_its_schedule(): void
    {
        $admin = User::factory()->admin()->create();
        $client = $this->createClient();

        $response = $this->actingAs($admin)->post(route('receivables.store'), [
            'client_id' => $client->id,
            'monto' => 1500,
            'tasa_interes_anual' => 8,
            'tasa_mora_mensual' => 5,
            'plazo' => 30,
            'frecuencia' => PaymentFrequency::Mensual->value,
            'fecha_desembolso' => '2026-01-01',
            'fecha_primer_pago' => '2026-01-08',
            'observaciones' => 'Contrato de prueba',
        ]);

        $receivable = Receivable::query()->firstOrFail();

        $response->assertRedirect(route('receivables.show', $receivable));
        $this->assertSame('CR-'.now()->year.'-0001', $receivable->codigo);
        $this->assertSame(ReceivableStatus::Activo, $receivable->estado);
        $this->assertSame(ReceivablePlanType::Tasa12, $receivable->tipo_plan);
        $this->assertCount(30, $receivable->installments);
        $this->assertEqualsWithDelta(1500, (float) $receivable->monto, 0.01);
        $this->assertEqualsWithDelta(55.33, (float) $receivable->cuota, 0.01);
        $this->assertEqualsWithDelta(10.00, (float) $receivable->installments()->orderBy('numero')->first()->interes, 0.001);
        $this->assertSame('2026-01-08', $receivable->installments()->orderBy('numero')->first()->fecha_vencimiento->toDateString());
        $this->assertSame('2026-02-08', $receivable->installments()->where('numero', 2)->firstOrFail()->fecha_vencimiento->toDateString());
    }

    #[Test]
    public function a_daily_rate_plan_can_be_created_with_weekly_installments(): void
    {
        $admin = User::factory()->admin()->create();
        $client = $this->createClient();

        $this->actingAs($admin)->get(route('receivables.create'))
            ->assertOk()
            ->assertSee('Plan (tasa diaria /365)')
            ->assertSee('Bisemanal');

        $this->actingAs($admin)->post(route('receivables.store'), [
            'client_id' => $client->id,
            'monto' => 1500,
            'tasa_interes_anual' => 8,
            'tasa_mora_mensual' => 5,
            'plazo' => 30,
            'frecuencia' => PaymentFrequency::Semanal->value,
            'tipo_plan' => ReceivablePlanType::Tasa365->value,
            'fecha_desembolso' => '2026-11-03',
            'fecha_primer_pago' => '2026-11-07',
        ])->assertRedirect();

        $receivable = Receivable::query()->firstOrFail();
        $cuotas = $receivable->installments()->orderBy('numero')->get();

        $this->assertSame(ReceivablePlanType::Tasa365, $receivable->tipo_plan);
        $this->assertCount(30, $cuotas);
        $this->assertEqualsWithDelta(50.17, (float) $receivable->cuota, 0.01);
        $this->assertEqualsWithDelta(0.33, (float) $cuotas[0]->interes, 0.001);
        $this->assertEqualsWithDelta(1450.16, (float) $cuotas[0]->saldo_pendiente, 0.01);
        $this->assertSame('2026-11-07', $cuotas[0]->fecha_vencimiento->toDateString());
        $this->assertSame('2026-11-14', $cuotas[1]->fecha_vencimiento->toDateString());
        $this->assertEqualsWithDelta(1505.10, (float) $receivable->total_a_pagar, 0.01);
    }

    #[Test]
    public function a_generated_schedule_uses_the_exact_excel_total(): void
    {
        $admin = User::factory()->admin()->create();
        $client = $this->createClient();

        $this->actingAs($admin)->post(route('receivables.store'), [
            'client_id' => $client->id,
            'monto' => 40000,
            'tasa_interes_anual' => 9,
            'tasa_mora_mensual' => 5,
            'plazo' => 36,
            'frecuencia' => PaymentFrequency::Mensual->value,
            'fecha_desembolso' => '2025-12-31',
            'fecha_primer_pago' => '2026-01-31',
        ])->assertRedirect();

        $receivable = Receivable::query()->firstOrFail();
        $ultima = $receivable->installments()->orderByDesc('numero')->firstOrFail();

        $montos = $receivable->installments()
            ->orderBy('numero')
            ->pluck('monto')
            ->map(fn ($monto): float => round((float) $monto, 2))
            ->all();

        $this->assertEqualsWithDelta(1271.99, (float) $receivable->cuota, 0.01);
        $this->assertEqualsWithDelta(5791.62, (float) $receivable->interes_total, 0.01);
        $this->assertEqualsWithDelta(45791.62, (float) $receivable->total_a_pagar, 0.01);
        $this->assertEqualsWithDelta(45791.62, (float) $receivable->installments()->sum('monto'), 0.01);
        $this->assertCount(35, collect($montos)->filter(fn ($monto): bool => abs($monto - 1271.99) < 0.001));
        $this->assertCount(0, collect($montos)->filter(fn ($monto): bool => abs($monto - 1271.98) < 0.001));
        $this->assertEqualsWithDelta(1271.97, (float) $ultima->monto, 0.01);
        $this->assertEqualsWithDelta(9.44, (float) $ultima->interes, 0.01);
        $this->assertEqualsWithDelta(1262.53, (float) $ultima->capital, 0.01);
    }

    #[Test]
    public function a_custom_code_can_be_supported_when_creating_a_receivable(): void
    {
        $admin = User::factory()->admin()->create();
        $client = $this->createClient();

        $this->actingAs($admin)->post(route('receivables.store'), [
            'client_id' => $client->id,
            'codigo' => 'cr-2026-0099',
            'monto' => 1500,
            'tasa_interes_anual' => 8,
            'plazo' => 1,
            'frecuencia' => PaymentFrequency::Unico->value,
            'fecha_desembolso' => '2026-01-01',
            'fecha_primer_pago' => '2026-01-08',
        ])->assertRedirect();

        $this->assertSame('CR-2026-0099', Receivable::query()->firstOrFail()->codigo);
    }

    #[Test]
    public function a_duplicate_custom_code_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();
        $client = $this->createClient();

        $data = [
            'client_id' => $client->id,
            'codigo' => 'CR-2026-0100',
            'monto' => 1500,
            'tasa_interes_anual' => 8,
            'plazo' => 1,
            'frecuencia' => PaymentFrequency::Unico->value,
            'fecha_desembolso' => '2026-01-01',
            'fecha_primer_pago' => '2026-01-08',
        ];

        $this->actingAs($admin)->post(route('receivables.store'), $data)->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('receivables.store'), $data)->assertSessionHasErrors('codigo');

        $this->assertDatabaseCount('receivables', 1);
    }

    #[Test]
    public function an_inactive_client_cannot_be_used_for_a_new_receivable(): void
    {
        $admin = User::factory()->admin()->create();
        $client = $this->createClient(['activo' => false]);

        $this->actingAs($admin)->post(route('receivables.store'), [
            'client_id' => $client->id,
            'monto' => 500,
            'tasa_interes_anual' => 8,
            'plazo' => 10,
            'frecuencia' => PaymentFrequency::Mensual->value,
            'fecha_desembolso' => '2026-01-01',
            'fecha_primer_pago' => '2026-01-08',
        ])->assertSessionHasErrors('client_id');

        $this->assertDatabaseCount('receivables', 0);
    }

    #[Test]
    public function a_receivable_can_be_cancelled(): void
    {
        $admin = User::factory()->admin()->create();
        $receivable = $this->createReceivable($this->createClient());

        $this->actingAs($admin)->post(route('receivables.cancel', $receivable), [
            'motivo' => 'Cliente canceló el contrato',
        ])->assertRedirect(route('receivables.show', $receivable));

        $this->assertSame(ReceivableStatus::Cancelado, $receivable->fresh()->estado);
    }

    #[Test]
    public function a_receivable_with_payments_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $receivable = $this->createReceivable($this->createClient());
        Payment::create([
            'receivable_id' => $receivable->id,
            'fecha_pago' => now()->toDateString(),
            'monto' => 25,
            'metodo' => PaymentMethod::Efectivo,
            'user_id' => $admin->id,
        ]);

        $this->actingAs($admin)->delete(route('receivables.destroy', $receivable))
            ->assertSessionHasErrors();

        $this->assertDatabaseHas('receivables', ['id' => $receivable->id]);
    }

    #[Test]
    public function a_receivable_without_payments_can_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $receivable = $this->createReceivable($this->createClient());
        Installment::create([
            'receivable_id' => $receivable->id,
            'numero' => 1,
            'fecha_vencimiento' => now()->addDays(7)->toDateString(),
            'monto' => 100,
            'interes' => 0,
            'capital' => 100,
            'saldo_pendiente' => 0,
            'monto_pagado' => 0,
            'mora_pagada' => 0,
        ]);

        $this->actingAs($admin)->delete(route('receivables.destroy', $receivable))
            ->assertRedirect(route('receivables.index'));

        $this->assertDatabaseMissing('receivables', ['id' => $receivable->id]);
        $this->assertDatabaseMissing('installments', ['receivable_id' => $receivable->id]);
    }

    #[Test]
    public function the_receivable_and_report_pdfs_can_be_downloaded(): void
    {
        $admin = User::factory()->admin()->create();
        $receivable = $this->createReceivable($this->createClient());

        $this->actingAs($admin)->get(route('receivables.pdf', $receivable))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->actingAs($admin)->get(route('receivables.estado.pdf', $receivable))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->actingAs($admin)->get(route('reports.receivables.pdf'))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->actingAs($admin)->get(route('reports.payables.pdf'))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->actingAs($admin)->get(route('reports.overdue.pdf'))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    #[Test]
    public function the_receivable_consolidated_report_can_be_filtered_and_totals_are_computed(): void
    {
        $admin = User::factory()->admin()->create();
        $clienteAlfa = $this->createClient(['nombre' => 'Cliente Alfa']);
        $clienteBeta = $this->createClient(['nombre' => 'Cliente Beta', 'dui' => '98765432-1']);

        $alfa = $this->createReceivable($clienteAlfa, [
            'codigo' => 'CR-CON-0001',
            'monto' => 1000,
            'total_a_pagar' => 1200,
            'fecha_desembolso' => '2026-01-15',
        ]);
        $beta = $this->createReceivable($clienteBeta, [
            'codigo' => 'CR-CON-0002',
            'monto' => 500,
            'total_a_pagar' => 600,
            'fecha_desembolso' => '2026-02-15',
            'estado' => ReceivableStatus::Pagado,
        ]);

        $this->actingAs($admin)->get(route('reports.receivables', ['q' => 'Alfa']))
            ->assertOk()
            ->assertSee($alfa->codigo)
            ->assertDontSee($beta->codigo)
            ->assertViewHas('totales.cantidad', 1)
            ->assertViewHas('totales.monto', 1000.0)
            ->assertViewHas('totales.total', 1200.0)
            ->assertViewHas('totales.saldo', 1200.0);

        $this->actingAs($admin)->get(route('reports.receivables', ['desde' => '2026-02-01']))
            ->assertOk()
            ->assertSee($beta->codigo)
            ->assertDontSee($alfa->codigo);

        $this->actingAs($admin)->get(route('reports.receivables', ['estado' => ReceivableStatus::Pagado->value]))
            ->assertOk()
            ->assertSee($beta->codigo)
            ->assertDontSee($alfa->codigo);
    }

    #[Test]
    public function the_upcoming_receivables_view_lists_future_installments_and_exports_a_pdf(): void
    {
        $admin = User::factory()->admin()->create();
        $cliente = $this->createClient();
        $receivable = $this->createReceivable($cliente);

        $proxima = Installment::create([
            'receivable_id' => $receivable->id,
            'numero' => 1,
            'fecha_vencimiento' => now()->addDays(10)->toDateString(),
            'monto' => 100,
            'capital' => 100,
            'saldo_pendiente' => 100,
        ]);
        $vencida = Installment::create([
            'receivable_id' => $receivable->id,
            'numero' => 2,
            'fecha_vencimiento' => now()->subDays(3)->toDateString(),
            'monto' => 100,
            'capital' => 100,
            'saldo_pendiente' => 100,
        ]);

        $this->actingAs($admin)->get(route('receivables.upcoming'))
            ->assertOk()
            ->assertSee('Próximos vencimientos y pendientes')
            ->assertSee($receivable->codigo)
            ->assertSee($cliente->nombre)
            ->assertSee($proxima->fecha_vencimiento->format('d/m/Y'))
            ->assertDontSee($vencida->fecha_vencimiento->format('d/m/Y'));

        $this->actingAs($admin)->get(route('receivables.upcoming.pdf', ['q' => $receivable->codigo]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    #[Test]
    public function the_receivable_detail_no_longer_offers_materials(): void
    {
        $admin = User::factory()->admin()->create();
        $receivable = $this->createReceivable($this->createClient());
        Payment::create([
            'receivable_id' => $receivable->id,
            'fecha_pago' => now()->toDateString(),
            'monto' => 25,
            'metodo' => PaymentMethod::Efectivo,
            'user_id' => $admin->id,
        ]);

        $this->actingAs($admin)->get(route('receivables.show', $receivable))
            ->assertOk()
            ->assertSee('Registrar abono')
            ->assertDontSee('Materiales entregados')
            ->assertDontSee('material_id');
    }

    #[Test]
    public function a_consultation_user_can_view_receivables_but_cannot_create_them(): void
    {
        $user = User::factory()->create(['role' => UserRole::Consulta]);
        $receivable = $this->createReceivable($this->createClient());

        $this->actingAs($user)->get(route('receivables.index'))
            ->assertOk()
            ->assertSee($receivable->codigo);
        $this->actingAs($user)->get(route('receivables.show', $receivable))->assertOk();
        $this->actingAs($user)->get(route('receivables.pdf', $receivable))->assertOk();
        $this->actingAs($user)->get(route('receivables.estado.pdf', $receivable))->assertOk();

        $this->actingAs($user)->get(route('receivables.create'))->assertForbidden();
        $this->actingAs($user)->post(route('receivables.store'), [])->assertForbidden();
        $this->actingAs($user)->post(route('receivables.cancel', $receivable))->assertForbidden();
        $this->actingAs($user)->delete(route('receivables.destroy', $receivable))->assertForbidden();
    }

    #[Test]
    public function an_irregular_receivable_is_created_without_a_visible_schedule(): void
    {
        $admin = User::factory()->admin()->create();
        $client = $this->createClient();

        $response = $this->actingAs($admin)->post(route('receivables.store'), [
            'client_id' => $client->id,
            'modalidad' => ReceivableModality::Irregular->value,
            'monto' => 1000,
            'tasa_mora_mensual' => 7.5,
            'plazo' => 6,
            'fecha_desembolso' => '2026-01-01',
            'fecha_vencimiento' => '2026-07-01',
            'observaciones' => 'Cuenta con pagos flexibles',
        ]);

        $receivable = Receivable::query()->firstOrFail();

        $response->assertRedirect(route('receivables.show', $receivable));
        $this->assertSame(ReceivableModality::Irregular, $receivable->modalidad);
        $this->assertSame(PaymentFrequency::Unico, $receivable->frecuencia);
        $this->assertSame(6, $receivable->plazo);
        $this->assertEqualsWithDelta(0, (float) $receivable->cuota, 0.001);
        $this->assertEqualsWithDelta(0, (float) $receivable->interes_total, 0.001);
        $this->assertEqualsWithDelta(1000, (float) $receivable->total_a_pagar, 0.001);
        $this->assertEqualsWithDelta(7.5, (float) $receivable->tasa_mora_mensual, 0.001);
        $this->assertSame('2026-07-01', $receivable->fecha_vencimiento->toDateString());
        $this->assertCount(1, $receivable->installments);

        $cuota = $receivable->installments->first();
        $this->assertSame('2026-07-01', $cuota->fecha_vencimiento->toDateString());
        $this->assertEqualsWithDelta(1000, (float) $cuota->monto, 0.001);
        $this->assertEqualsWithDelta(1000, (float) $cuota->capital, 0.001);

        $this->actingAs($admin)->get(route('receivables.show', $receivable))
            ->assertOk()
            ->assertSee('Pagos Flexibles')
            ->assertSee('Sin intereses ordinarios')
            ->assertDontSee('Plan de pagos')
            ->assertDontSee('Contrato en PDF')
            ->assertDontSee('Plan en PDF')
            ->assertDontSee('Cobrar esta cuota');

        $this->actingAs($admin)->get(route('receivables.pdf', $receivable))
            ->assertNotFound();
    }

    #[Test]
    public function an_irregular_receivable_requires_a_due_date_and_a_term(): void
    {
        $admin = User::factory()->admin()->create();
        $client = $this->createClient();

        $this->actingAs($admin)->post(route('receivables.store'), [
            'client_id' => $client->id,
            'modalidad' => ReceivableModality::Irregular->value,
            'monto' => 1000,
            'fecha_desembolso' => '2026-01-01',
        ])->assertSessionHasErrors(['fecha_vencimiento', 'plazo']);

        $this->assertDatabaseCount('receivables', 0);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createClient(array $attributes = []): Client
    {
        return Client::create(array_merge([
            'nombre' => 'Cliente Contrato',
            'dui' => '01234567-8',
            'activo' => true,
        ], $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createReceivable(Client $client, array $attributes = []): Receivable
    {
        return Receivable::create(array_merge([
            'codigo' => 'CR-'.now()->year.'-'.str_pad((string) (Receivable::count() + 1), 4, '0', STR_PAD_LEFT),
            'client_id' => $client->id,
            'monto' => 100,
            'tasa_interes_anual' => 0,
            'plazo' => 1,
            'frecuencia' => PaymentFrequency::Unico,
            'fecha_desembolso' => now()->toDateString(),
            'fecha_primer_pago' => now()->addDays(7)->toDateString(),
            'cuota' => 100,
            'interes_total' => 0,
            'total_a_pagar' => 100,
            'tasa_mora_mensual' => 5,
            'estado' => ReceivableStatus::Activo,
        ], $attributes));
    }
}
