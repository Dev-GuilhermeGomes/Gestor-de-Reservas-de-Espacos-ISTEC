<?php

namespace Database\Factories;

use App\Models\TipoUtilizacao;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TipoUtilizacao>
 */
class TipoUtilizacaoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'codigo' => fake()->unique()->lexify('TIPO_????'),
            'nome' => fake()->words(2, true),
            'prioridade' => fake()->numberBetween(1, 10),
        ];
    }

    public function reuniao(): static
    {
        return $this->state(fn (): array => [
            'codigo' => 'REUNIAO',
            'nome' => 'Reunião',
            'prioridade' => 2,
        ]);
    }

    public function evento(): static
    {
        return $this->state(fn (): array => [
            'codigo' => TipoUtilizacao::EVENTO,
            'nome' => 'Evento institucional',
            'prioridade' => 4,
        ]);
    }
}
