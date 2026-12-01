<?php

namespace Database\Factories;

use App\Enums\ClientType;
use App\Models\Client;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Client>
 */
class ClientFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tipo' => ClientType::Natural,
            'nombre' => fake()->name(),
            'dui' => fake()->unique()->numerify('########-#'),
            'nit' => fake()->unique()->numerify('########-#'),
            'nrc' => null,
            'representante_legal' => null,
            'telefono' => fake()->phoneNumber(),
            'email' => fake()->unique()->safeEmail(),
            'direccion' => Str::limit(fake()->address(), 255, ''),
            'notas' => null,
            'activo' => true,
        ];
    }

    public function juridica(): static
    {
        return $this->state(fn () => [
            'tipo' => ClientType::Juridica,
            'dui' => null,
            'nrc' => fake()->unique()->numerify('######-#'),
            'representante_legal' => fake()->name(),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => [
            'activo' => false,
        ]);
    }
}
