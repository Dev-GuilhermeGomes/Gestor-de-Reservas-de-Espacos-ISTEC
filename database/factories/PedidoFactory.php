<?php

namespace Database\Factories;

use App\Models\Espaco;
use App\Models\Pedido;
use App\Models\TipoUtilizacao;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pedido>
 */
class PedidoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $inicio = now()->addDays(2)->setTime(10, 0);

        return [
            'utilizador_id' => User::factory(),
            'espaco_id' => Espaco::factory(),
            'tipo_utilizacao_id' => TipoUtilizacao::factory(),
            'inicio' => $inicio,
            'fim' => $inicio->copy()->addHours(2),
            'participantes' => 5,
            'motivo' => fake()->sentence(),
            'estado' => 'APROVADA',
        ];
    }
}
