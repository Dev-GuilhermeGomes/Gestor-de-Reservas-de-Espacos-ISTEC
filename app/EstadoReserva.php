<?php

namespace App;

enum EstadoReserva: string
{
    case Pendente = 'PENDENTE';
    case Aprovada = 'APROVADA';
    case Recusada = 'RECUSADA';
    case ReagendamentoProposto = 'REAGENDAMENTO_PROPOSTO';
    case Cancelada = 'CANCELADA';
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
            self::ReagendamentoProposto => 'Reagendamento proposto',
            self::Cancelada => 'Cancelada',
            self::Concluida => 'Concluída',
        };
    }
}
