<?php

namespace Database\Factories;

use App\Enums\SupplierType;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Supplier>
 */
class SupplierFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tipo' => SupplierType::Juridica,
            'nombre' => fake()->company(),
            'dui' => null,
            'nit' => fake()->unique()->numerify('########-#'),
            'nrc' => fake()->numerify('######-#'),
            'representante_legal' => fake()->name(),
            'telefono' => fake()->phoneNumber(),
            'email' => fake()->unique()->safeEmail(),
            'direccion' => Str::limit(fake()->address(), 255, ''),
            'notas' => null,
            'activo' => true,
        ];
    }

    public function natural(): static
    {
        return $this->state(fn () => [
            'tipo' => SupplierType::Natural,
            'dui' => fake()->unique()->numerify('########-#'),
            'nit' => null,
            'nrc' => null,
            'representante_legal' => null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => [
            'activo' => false,
        ]);
    }
}
