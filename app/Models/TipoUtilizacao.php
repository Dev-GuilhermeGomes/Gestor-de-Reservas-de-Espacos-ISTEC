<?php

namespace App\Models;

use Database\Factories\TipoUtilizacaoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TipoUtilizacao extends Model
{
    /** @use HasFactory<TipoUtilizacaoFactory> */
    use HasFactory;

    /**
     * Os eventos institucionais são os únicos pedidos que precisam de aprovação do gestor.
     */
    public const EVENTO = 'EVENTO';

    protected $table = 'tipos_utilizacao';

    public $timestamps = false;

    protected $fillable = [
        'codigo',
        'nome',
        'prioridade',
    ];

    public function eEvento(): bool
    {
        return $this->codigo === self::EVENTO;
    }
}
