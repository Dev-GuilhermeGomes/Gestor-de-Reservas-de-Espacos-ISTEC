<?php

namespace Tests\Feature;

use App\Models\Reserva;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class ReservaScopeTest extends TestCase
{
    public function test_scope_sobrepostas_filters_active_reservations_in_the_same_space_and_time(): void
    {
        $inicio = CarbonImmutable::parse('2026-11-25 10:00:00');
        $fim = CarbonImmutable::parse('2026-11-25 11:00:00');

        $query = Reserva::sobrepostas(
            12,
            $inicio,
            $fim,
        );

        $this->assertSame(
            'select * from "reservas" where "espaco_id" = ? and "estado" in (?, ?) and "inicio" < ? and "fim" > ?',
            $query->toSql(),
        );
        $this->assertSame(
            [
                12,
                'PENDENTE',
                'APROVADA',
                $fim,
                $inicio,
            ],
            $query->getBindings(),
        );
    }
}
