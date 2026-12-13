<?php

namespace Tests\Feature;

use App\Enums\PaymentFrequency;
use App\Enums\PaymentMethod;
use App\Enums\ReceivableModality;
use App\Enums\ReceivableStatus;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Installment;
use App\Models\Payment;
use App\Models\Receivable;
use App\Models\User;
use App\Services\MoraService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MoraExonerationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function an_operator_can_exonerate_mora_on_a_fully_paid_receivable(): void
    {
        $this->travelTo('2026-01-31');

        $operador = User::factory()->operador()->create(['name' => 'Operador Uno']);
        $receivable = $this->paidReceivable();

        $response = $this->actingAs($operador)->post(route('receivables.exonerar-mora', $receivable), [
            'motivo' => 'Cliente con dificultades económicas',
        ]);

        $response->assertRedirect(route('receivables.show', $receivable));
        $response->assertSessionHas('success', 'Se exoneraron $50.00 de mora. La cuenta queda cerrada.');

        $installment = $receivable->installments()->firstOrFail();
        $receivable->refresh();

        $this->assertEqualsWithDelta(50, (float) $installment->mora_exonerada, 0.01);
        $this->assertEqualsWithDelta(0, (float) $installment->mora_pagada, 0.01);
        $this->assertSame('2026-01-31', $installment->mora_fecha_hasta->toDateString());
        $this->assertSame(ReceivableStatus::Pagado, $receivable->estado);
        $this->assertEqualsWithDelta(0, $receivable->saldo_pendiente, 0.01);
        $this->assertStringContainsString('Mora exonerada el 31/01/2026 por $50.00 (Operador Uno)', $receivable->observaciones);
        $this->assertStringContainsString('Cliente con dificultades económicas', $receivable->observaciones);

        $mora = app(MoraService::class)->totales($receivable->fresh('installments'), '2026-03-31');
        $this->assertEqualsWithDelta(50, $mora['calculada'], 0.01);
        $this->assertEqualsWithDelta(50, $mora['exonerada'], 0.01);
        $this->assertEqualsWithDelta(0, $mora['pendiente'], 0.01);
    }

    #[Test]
    public function the_exoneration_button_is_only_shown_on_paid_receivables_with_pending_mora(): void
    {
        $this->travelTo('2026-01-31');

        $operador = User::factory()->operador()->create();
        $paid = $this->paidReceivable();
        $unpaid = $this->paidReceivable(pagado: 400, estado: ReceivableStatus::Activo);

        $this->actingAs($operador)->get(route('receivables.show', $paid))
            ->assertOk()
            ->assertSee('Exonerar mora');

        $this->actingAs($operador)->get(route('receivables.show', $unpaid))
            ->assertOk()
            ->assertDontSee('Exonerar mora');
    }

    #[Test]
    public function after_exoneration_the_collection_buttons_disappear(): void
    {
        $this->travelTo('2026-01-31');

        $operador = User::factory()->operador()->create();
        $receivable = $this->paidReceivable();

        $this->actingAs($operador)->post(route('receivables.exonerar-mora', $receivable), [
            'motivo' => 'Condonación autorizada',
        ])->assertRedirect();

        $this->actingAs($operador)->get(route('receivables.show', $receivable))
            ->assertOk()
            ->assertDontSee('Exonerar mora')
            ->assertDontSee('Cobrar mora pendiente');
    }

    #[Test]
    public function mora_cannot_be_exonerated_while_the_receivable_has_a_balance(): void
    {
        $this->travelTo('2026-01-31');

        $operador = User::factory()->operador()->create();
        $receivable = $this->paidReceivable(pagado: 400, estado: ReceivableStatus::Activo);

        $this->actingAs($operador)->post(route('receivables.exonerar-mora', $receivable), [
            'motivo' => 'Intento inválido',
        ])->assertSessionHasErrors('estado');

        $installment = $receivable->installments()->firstOrFail();
        $this->assertEqualsWithDelta(0, (float) $installment->mora_exonerada, 0.01);
        $this->assertNull($installment->mora_fecha_hasta);
    }

    #[Test]
    public function mora_cannot_be_exonerated_when_there_is_nothing_pending(): void
    {
        $this->travelTo('2026-01-01');

        $operador = User::factory()->operador()->create();
        $receivable = $this->paidReceivable();

        $this->actingAs($operador)->post(route('receivables.exonerar-mora', $receivable), [
            'motivo' => 'Sin mora pendiente',
        ])->assertSessionHasErrors('estado');
    }

    #[Test]
    public function a_reason_is_required_to_exonerate_mora(): void
    {
        $this->travelTo('2026-01-31');

        $operador = User::factory()->operador()->create();
        $receivable = $this->paidReceivable();

        $this->actingAs($operador)->post(route('receivables.exonerar-mora', $receivable), [])
            ->assertSessionHasErrors('motivo');

        $installment = $receivable->installments()->firstOrFail();
        $this->assertEqualsWithDelta(0, (float) $installment->mora_exonerada, 0.01);
    }

    #[Test]
    public function a_consultation_user_cannot_exonerate_mora(): void
    {
        $this->travelTo('2026-01-31');

        $consulta = User::factory()->create(['role' => UserRole::Consulta]);
        $receivable = $this->paidReceivable();

        $this->actingAs($consulta)->post(route('receivables.exonerar-mora', $receivable), [
            'motivo' => 'Sin permiso',
        ])->assertForbidden();

        $installment = $receivable->installments()->firstOrFail();
        $this->assertEqualsWithDelta(0, (float) $installment->mora_exonerada, 0.01);
    }

    #[Test]
    public function guests_are_redirected_to_login_when_exonerating_mora(): void
    {
        $receivable = $this->paidReceivable();

        $this->post(route('receivables.exonerar-mora', $receivable), [
            'motivo' => 'Sin sesión',
        ])->assertRedirect(route('login'));
    }

    private function paidReceivable(float $pagado = 1000, ReceivableStatus $estado = ReceivableStatus::Pagado): Receivable
    {
        $client = Client::create([
            'nombre' => 'Cliente Exoneración',
            'activo' => true,
        ]);

        $receivable = Receivable::create([
            'codigo' => 'CR-'.now()->year.'-'.str_pad((string) (Receivable::count() + 1), 4, '0', STR_PAD_LEFT),
            'client_id' => $client->id,
            'monto' => 1000,
            'tasa_interes_anual' => 0,
            'plazo' => 1,
            'frecuencia' => PaymentFrequency::Unico,
            'modalidad' => ReceivableModality::Plan,
            'fecha_desembolso' => '2026-01-01',
            'fecha_primer_pago' => '2026-01-01',
            'cuota' => 1000,
            'interes_total' => 0,
            'total_a_pagar' => 1000,
            'tasa_mora_mensual' => 5,
            'estado' => $estado,
        ]);

        Payment::create([
            'receivable_id' => $receivable->id,
            'fecha_pago' => '2026-01-30',
            'monto' => $pagado,
            'metodo' => PaymentMethod::Efectivo,
        ]);

        Installment::create([
            'receivable_id' => $receivable->id,
            'numero' => 1,
            'fecha_vencimiento' => '2026-01-01',
            'monto' => 1000,
            'interes' => 0,
            'capital' => 1000,
            'saldo_pendiente' => 0,
            'abono_extra' => 0,
            'monto_pagado' => $pagado,
            'mora_base' => $pagado >= 1000 ? 1000 : null,
        ]);

        return $receivable;
    }
}
