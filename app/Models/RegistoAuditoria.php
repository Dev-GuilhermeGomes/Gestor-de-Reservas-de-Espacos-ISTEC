<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegistoAuditoria extends Model
{
    protected $table = 'registos_auditoria';

    public $timestamps = false;

    protected $fillable = [
        'utilizador_id',
        'acao',
        'entidade',
        'entidade_id',
        'detalhes',
        'ocorrido_em',
    ];

    protected function casts(): array
    {
        return [
            'ocorrido_em' => 'datetime',
        ];
    }

    public function utilizador(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  array<string, mixed>  $detalhes
     */
    public static function registar(?int $utilizadorId, string $acao, string $entidade, int $entidadeId, array $detalhes = []): self
    {
        return self::query()->create([
            'utilizador_id' => $utilizadorId,
            'acao' => $acao,
            'entidade' => $entidade,
            'entidade_id' => $entidadeId,
            'detalhes' => json_encode($detalhes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'ocorrido_em' => now(),
        ]);
    }
}
