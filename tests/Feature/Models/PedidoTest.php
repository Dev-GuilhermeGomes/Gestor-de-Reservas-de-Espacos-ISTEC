<?php

namespace Tests\Feature\Models;

use App\EstadoReserva;
use App\Models\Pedido;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PedidoTest extends TestCase
{
    #[DataProvider('reservas')]
    public function test_explains_why_reservation_can_no_longer_be_changed(EstadoReserva $estado, string $inicio, ?string $motivo): void
    {
        $this->travelTo('2026-12-02 10:00:00');
        $reserva = new Pedido;
        $reserva->setDateFormat('Y-m-d H:i:s');
        $reserva->estado = $estado;
        $reserva->inicio = Carbon::parse($inicio);

        $this->assertSame($motivo, $reserva->motivoParaNaoModificar());
        $this->assertSame($motivo === null, $reserva->podeSerModificada());
    }

    /**
     * @return array<string, array{EstadoReserva, string, ?string}>
     */
    public static function reservas(): array
    {
        return [
            'pendente no futuro' => [EstadoReserva::Pendente, '2026-12-03 10:00', null],
            'aprovada daqui a exatamente 30 minutos' => [EstadoReserva::Aprovada, '2026-12-02 10:30', null],
            'aprovada daqui a 29 minutos' => [EstadoReserva::Aprovada, '2026-12-02 10:29', 'Começa em menos de 30 minutos'],
            'pendente que já passou' => [EstadoReserva::Pendente, '2026-11-19 20:37', 'Já passou'],
            'recusada no futuro' => [EstadoReserva::Recusada, '2026-12-03 10:00', 'Recusada'],
            'concluída' => [EstadoReserva::Concluida, '2026-11-09 00:24', 'Concluída'],
        ];
    }
}
