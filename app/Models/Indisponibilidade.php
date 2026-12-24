<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\IndisponibilidadeFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Indisponibilidade extends Model
{
    /** @use HasFactory<IndisponibilidadeFactory> */
    use HasFactory;

    /**
     * Estado escolhido pelo gestor => texto guardado na coluna "motivo".
     *
     * @var array<string, string>
     */
    public const ESTADOS = [
        'DISPONIVEL' => 'Disponível',
        'INDISPONIVEL' => 'Indisponível',
        'CANCELADO' => 'Cancelada',
        'MANUTENCAO' => 'Manutenção',
    ];

    /**
     * Motivos que já não bloqueiam o espaço, mas ficam guardados para manter o histórico.
     *
     * @var list<string>
     */
    public const MOTIVOS_SEM_BLOQUEIO = ['Disponível', 'Cancelada'];

    protected $table = 'indisponibilidades';

    protected $fillable = [
        'espaco_id',
        'inicio',
        'fim',
        'motivo',
        'criado_por',
    ];

    protected function casts(): array
    {
        return [
            'inicio' => 'datetime',
            'fim' => 'datetime',
        ];
    }

    public function espaco(): BelongsTo
    {
        return $this->belongsTo(Espaco::class);
    }

    /**
     * Só as indisponibilidades que impedem reservas no intervalo [inicio, fim).
     */
    public function scopeABloquear(Builder $query, CarbonInterface|string $inicio, CarbonInterface|string $fim): void
    {
        $query->whereNotIn('motivo', self::MOTIVOS_SEM_BLOQUEIO)
            ->where('inicio', '<', $fim)
            ->where('fim', '>', $inicio);
    }
}
