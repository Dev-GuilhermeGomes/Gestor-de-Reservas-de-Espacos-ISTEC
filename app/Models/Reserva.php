<?php

namespace App\Models;

use App\EstadoReserva;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reserva extends Model
{
    /** Antecedência mínima (em minutos) para criar, alterar ou cancelar uma reserva. */
    public const MINUTOS_ANTECEDENCIA = 30;

    /**
     * utilizador_id fica de fora de propósito: o dono é sempre definido pela relação auth()->user()->reservas().
     *
     * @var list<string>
     */
    protected $fillable = ['espaco_id', 'tipo_utilizacao_id', 'participantes', 'motivo', 'inicio', 'fim', 'estado'];

    /**
     * @return BelongsTo<User, $this>
     */
    public function utilizador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'utilizador_id');
    }

    /**
     * @return BelongsTo<Espaco, $this>
     */
    public function espaco(): BelongsTo
    {
        return $this->belongsTo(Espaco::class, 'espaco_id');
    }

    protected function casts(): array
    {
        return [
            'inicio' => 'datetime',
            'fim' => 'datetime',
            'estado' => EstadoReserva::class,
        ];
    }

    /**
     * A reserva ainda pode ser alterada ou cancelada pelo utilizador?
     */
    public function podeSerModificada(): bool
    {
        return in_array($this->estado, EstadoReserva::ativos(), true)
            && $this->inicio->gte(now()->addMinutes(self::MINUTOS_ANTECEDENCIA));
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
