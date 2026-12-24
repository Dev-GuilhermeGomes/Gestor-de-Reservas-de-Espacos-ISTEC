<?php

namespace Database\Factories;

use App\Models\Espaco;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Espaco>
 */
class EspacoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'edificio' => 'Edifício '.fake()->randomElement(['A', 'B', 'C']),
            'nome' => 'Sala '.fake()->unique()->numberBetween(1, 999),
            'tipo' => 'SALA',
            'capacidade' => fake()->numberBetween(10, 60),
            'piso' => fake()->numberBetween(0, 4),
            'descricao' => null,
            'ativo' => true,
        ];
    }

    public function inativo(): static
    {
        return $this->state(fn (): array => ['ativo' => false]);
    }
}
