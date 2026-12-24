<?php

namespace App\Models;

use Database\Factories\PedidoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pedido extends Model
{
    /** @use HasFactory<PedidoFactory> */
    use HasFactory;

    /**
     * Estados que ocupam o espaço e por isso contam para os conflitos de horário.
     *
     * @var list<string>
     */
    public const ESTADOS_ATIVOS = ['PENDENTE', 'APROVADA'];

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

    public function tipoUtilizacao(): BelongsTo
    {
        return $this->belongsTo(TipoUtilizacao::class, 'tipo_utilizacao_id');
    }
}
