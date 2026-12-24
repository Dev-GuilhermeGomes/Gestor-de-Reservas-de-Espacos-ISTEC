<?php

namespace Database\Factories;

use App\Models\Espaco;
use App\Models\Indisponibilidade;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Indisponibilidade>
 */
class IndisponibilidadeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $inicio = now()->addDay()->setTime(9, 0);

        return [
            'espaco_id' => Espaco::factory(),
            'inicio' => $inicio,
            'fim' => $inicio->copy()->addHours(4),
            'motivo' => Indisponibilidade::ESTADOS['MANUTENCAO'],
            'criado_por' => null,
        ];
    }
}
