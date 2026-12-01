<?php

namespace Tests\Feature;

use App\Enums\ClientType;
use App\Enums\PaymentFrequency;
use App\Enums\ReceivableStatus;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Receivable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientManagementTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function guests_are_redirected_to_the_login_screen(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('clients.index'))->assertRedirect(route('login'));
    }

    #[Test]
    public function an_admin_can_register_a_client_and_the_dui_is_normalized(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('clients.store'), [
            'tipo' => ClientType::Natural->value,
            'nombre' => 'Juan Carlos Pérez',
            'dui' => '012345678',
            'nit' => '0615-123456-123-4',
            'telefono' => '7000-0000',
            'email' => 'juan@example.com',
            'direccion' => 'San Salvador',
            'activo' => '1',
        ]);

        $client = Client::query()->firstOrFail();

        $response->assertRedirect(route('clients.show', $client));
        $this->assertSame(ClientType::Natural, $client->tipo);
        $this->assertSame('01234567-8', $client->dui);
        $this->assertNull($client->nit);
        $this->assertTrue($client->activo);
        $this->assertSame('Juan Carlos Pérez', $client->nombre);
    }

    #[Test]
    public function a_natural_client_requires_a_dui(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('clients.store'), [
            'tipo' => ClientType::Natural->value,
            'nombre' => 'Persona sin DUI',
        ])->assertSessionHasErrors('dui');

        $this->assertDatabaseCount('clients', 0);
    }

    #[Test]
    public function a_juridical_client_requires_nit_nrc_and_legal_representative(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('clients.store'), [
            'tipo' => ClientType::Juridica->value,
            'nombre' => 'Empresa Incompleta',
        ])->assertSessionHasErrors(['nit', 'nrc', 'representante_legal']);

        $this->assertDatabaseCount('clients', 0);
    }

    #[Test]
    public function a_juridical_client_is_registered_with_its_fiscal_data_and_without_dui(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('clients.store'), [
            'tipo' => ClientType::Juridica->value,
            'nombre' => 'Comercial Pérez, S.A. de C.V.',
            'dui' => '01234567-8',
            'nit' => '0614-123456-123-4',
            'nrc' => '123456-7',
            'representante_legal' => 'María Fernanda Gómez',
            'telefono' => '2200-0000',
            'email' => 'contacto@perez.com',
            'direccion' => 'San Salvador',
        ])->assertRedirect();

        $client = Client::query()->firstOrFail();

        $this->assertSame(ClientType::Juridica, $client->tipo);
        $this->assertNull($client->dui);
        $this->assertSame('0614-123456-123-4', $client->nit);
        $this->assertSame('123456-7', $client->nrc);
        $this->assertSame('María Fernanda Gómez', $client->representante_legal);
    }

    #[Test]
    public function a_client_can_be_updated_and_deactivated(): void
    {
        $admin = User::factory()->admin()->create();
        $client = $this->createClient(['nombre' => 'Cliente Original', 'activo' => true]);

        $this->actingAs($admin)->put(route('clients.update', $client), [
            'nombre' => 'Cliente Actualizado',
            'dui' => '01234567-8',
            'telefono' => '7777-7777',
            'activo' => '0',
        ])->assertRedirect(route('clients.show', $client));

        $client->refresh();

        $this->assertSame('Cliente Actualizado', $client->nombre);
        $this->assertFalse($client->activo);
    }

    #[Test]
    public function the_dui_and_nit_must_be_unique(): void
    {
        $admin = User::factory()->admin()->create();
        $this->createClient(['tipo' => ClientType::Natural, 'dui' => '01234567-8']);
        $this->createClient([
            'tipo' => ClientType::Juridica,
            'dui' => null,
            'nit' => '0615-123456-123-4',
            'nrc' => '123456-7',
            'representante_legal' => 'Representante Legal',
        ]);

        $this->actingAs($admin)->post(route('clients.store'), [
            'tipo' => ClientType::Natural->value,
            'nombre' => 'Otro Cliente',
            'dui' => '01234567-8',
        ])->assertSessionHasErrors('dui');

        $this->actingAs($admin)->post(route('clients.store'), [
            'tipo' => ClientType::Juridica->value,
            'nombre' => 'Otra Empresa',
            'nit' => '0615-123456-123-4',
            'nrc' => '765432-1',
            'representante_legal' => 'Otro Representante',
        ])->assertSessionHasErrors('nit');

        $this->assertDatabaseCount('clients', 2);
    }

    #[Test]
    public function a_client_with_receivables_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $client = $this->createClient();
        $this->createReceivable($client);

        $this->actingAs($admin)->delete(route('clients.destroy', $client))
            ->assertSessionHasErrors();

        $this->assertDatabaseHas('clients', ['id' => $client->id]);
    }

    #[Test]
    public function a_client_without_receivables_can_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $client = $this->createClient();

        $this->actingAs($admin)->delete(route('clients.destroy', $client))
            ->assertRedirect(route('clients.index'));

        $this->assertDatabaseMissing('clients', ['id' => $client->id]);
    }

    #[Test]
    public function a_consultation_user_can_list_clients_but_cannot_manage_them(): void
    {
        $user = User::factory()->create(['role' => UserRole::Consulta]);
        $client = $this->createClient();

        $this->actingAs($user)->get(route('clients.index'))
            ->assertOk()
            ->assertSee($client->nombre);
        $this->actingAs($user)->get(route('clients.show', $client))->assertOk();

        $this->actingAs($user)->get(route('clients.create'))->assertForbidden();
        $this->actingAs($user)->post(route('clients.store'), ['nombre' => 'No permitido'])->assertForbidden();
        $this->actingAs($user)->delete(route('clients.destroy', $client))->assertForbidden();
    }

    #[Test]
    public function the_client_form_offers_both_client_types(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('clients.create'))
            ->assertOk()
            ->assertSee('Persona natural')
            ->assertSee('Persona jurídica')
            ->assertSee('NRC')
            ->assertSee('Representante legal');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createClient(array $attributes = []): Client
    {
        return Client::create(array_merge([
            'tipo' => ClientType::Natural,
            'nombre' => 'Cliente de Prueba',
            'dui' => '01234567-8',
            'telefono' => '7000-0000',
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
