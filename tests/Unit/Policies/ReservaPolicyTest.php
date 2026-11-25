<?php

namespace Tests\Unit\Policies;

use App\EstadoReserva;
use App\Models\Reserva;
use App\Models\User;
use App\Policies\ReservaPolicy;
use Carbon\Carbon;
use Tests\TestCase;

class ReservaPolicyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-25 10:00'));
    }

    public function test_dono_pode_alterar_reserva_pendente_com_antecedencia(): void
    {
        $resposta = (new ReservaPolicy)->update($this->utilizador(1), $this->reserva(1, EstadoReserva::Pendente, '2026-11-25 11:00'));

        $this->assertTrue($resposta->allowed());
    }

    public function test_reserva_de_outro_utilizador_devolve_404(): void
    {
        $resposta = (new ReservaPolicy)->update($this->utilizador(2), $this->reserva(1, EstadoReserva::Pendente, '2026-11-25 11:00'));

        $this->assertTrue($resposta->denied());
        $this->assertSame(404, $resposta->status());
    }

    public function test_reserva_recusada_nao_pode_ser_alterada(): void
    {
        $resposta = (new ReservaPolicy)->update($this->utilizador(1), $this->reserva(1, EstadoReserva::Recusada, '2026-11-25 11:00'));

        $this->assertTrue($resposta->denied());
        $this->assertNull($resposta->status());
    }

    public function test_reserva_a_menos_de_30_minutos_nao_pode_ser_cancelada(): void
    {
        $resposta = (new ReservaPolicy)->delete($this->utilizador(1), $this->reserva(1, EstadoReserva::Aprovada, '2026-11-25 10:29'));

        $this->assertTrue($resposta->denied());
    }

    public function test_reserva_a_exatamente_30_minutos_ainda_pode_ser_cancelada(): void
    {
        $resposta = (new ReservaPolicy)->delete($this->utilizador(1), $this->reserva(1, EstadoReserva::Aprovada, '2026-11-25 10:30'));

        $this->assertTrue($resposta->allowed());
    }

    private function utilizador(int $id): User
    {
        $utilizador = new User;
        $utilizador->id = $id;

        return $utilizador;
    }

    private function reserva(int $utilizadorId, EstadoReserva $estado, string $inicio): Reserva
    {
        $reserva = new Reserva;
        $reserva->utilizador_id = $utilizadorId;
        $reserva->estado = $estado;
        $reserva->inicio = Carbon::parse($inicio);

        return $reserva;
    }
}
