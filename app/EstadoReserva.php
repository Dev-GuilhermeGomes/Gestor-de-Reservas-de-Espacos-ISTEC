<?php

namespace App;

enum EstadoReserva: string
{
    case Pendente = 'PENDENTE';
    case Aprovada = 'APROVADA';
    case Recusada = 'RECUSADA';
    case Cancelada = 'CANCELADA';

    case ReagendamentoProposto = 'REAGENDAMENTO_PROPOSTO';

    case Concluida = 'CONCLUIDA';

    public static function ativos(): array
    {
        return [self::Pendente, self::Aprovada];
    }

    public function label(): string
    {
        return match ($this) {
            self::Pendente => 'Pendente',
            self::Aprovada => 'Aprovada',
            self::Recusada => 'Recusada',
            self::Cancelada => 'Cancelada',
            self::ReagendamentoProposto => 'Reagendamento proposto',
            self::Concluida => 'Concluída',
        };
    }
}
