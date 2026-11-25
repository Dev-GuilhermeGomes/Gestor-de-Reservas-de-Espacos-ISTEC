<?php

namespace Tests\Unit\Models;

use App\EstadoReserva;
use App\Models\Reserva;
use PHPUnit\Framework\TestCase;

class ReservaTest extends TestCase
{
    public function test_estado_is_cast_to_enum_and_serialized_as_backing_value(): void
    {
        $reserva = new Reserva;
        $reserva->setRawAttributes(['estado' => 'PENDENTE']);

        $this->assertSame(EstadoReserva::Pendente, $reserva->estado);

        $reserva->estado = EstadoReserva::Cancelada;

        $this->assertSame('CANCELADA', $reserva->getAttributes()['estado']);
    }

    /**
     * Os valores vêm da constraint reservas_estado_check da base de dados.
     */
    public function test_enum_aceita_todos_os_estados_permitidos_pela_base_de_dados(): void
    {
        foreach (['PENDENTE', 'APROVADA', 'RECUSADA', 'REAGENDAMENTO_PROPOSTO', 'CANCELADA', 'CONCLUIDA'] as $valor) {
            $this->assertNotEmpty(EstadoReserva::from($valor)->label());
        }
    }
}
