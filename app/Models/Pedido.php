<?php

namespace App\Models;

use App\EstadoReserva;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pedido extends Model
{
    /** Antecedência mínima (em minutos) para criar, alterar ou cancelar uma reserva. */
    public const MINUTOS_ANTECEDENCIA = 30;

    protected $table = 'reservas';

    protected $fillable = [
        'utilizador_id',
        'espaco_id',
        'tipo_utilizacao_id',
        'inicio',
        'fim',
        'participantes',
        'motivo',
        'estado',
        'decidido_por',
        'decidido_em',
        'justificacao_decisao',
    ];

    protected function casts(): array
    {
        return [
            'inicio' => 'datetime',
            'fim' => 'datetime',
            'decidido_em' => 'datetime',
            'estado' => EstadoReserva::class,
        ];
    }

    public function espaco(): BelongsTo
    {
        return $this->belongsTo(Espaco::class);
    }

    public function utilizador(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * A reserva ainda pode ser alterada ou cancelada pelo utilizador?
     */
    public function podeSerModificada(): bool
    {
        return $this->motivoParaNaoModificar() === null;
    }

    /**
     * Porque é que a reserva já não pode ser alterada ou cancelada (null se ainda pode).
     */
    public function motivoParaNaoModificar(): ?string
    {
        return match (true) {
            ! in_array($this->estado, EstadoReserva::ativos(), true) => $this->estado->label(),
            $this->inicio->isPast() => 'Já passou',
            $this->inicio->lt(now()->addMinutes(self::MINUTOS_ANTECEDENCIA)) => 'Começa em menos de '.self::MINUTOS_ANTECEDENCIA.' minutos',
            default => null,
        };
    }

    /**
     * Reservas ativas da mesma sala que chocam com o intervalo [inicio, fim).
     */
    public function scopeSobrepostas(Builder $query, int $espacoId, CarbonInterface $inicio, CarbonInterface $fim): void
    {
        $query->where('espaco_id', $espacoId)
            ->whereIn('estado', EstadoReserva::ativos())
            ->where('inicio', '<', $fim)
            ->where('fim', '>', $inicio);
    }
}
