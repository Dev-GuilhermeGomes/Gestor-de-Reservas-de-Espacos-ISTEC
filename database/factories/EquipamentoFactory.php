<?php

namespace Database\Factories;

use App\Models\Equipamento;
use App\Models\Espaco;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Equipamento>
 */
class EquipamentoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'espaco_id' => Espaco::factory(),
            'nome' => fake()->randomElement(['Projetor', 'Quadro interativo', 'Colunas', 'Microfone']),
            'descricao' => null,
            'reservavel' => false,
            'ativo' => true,
        ];
    }
}
