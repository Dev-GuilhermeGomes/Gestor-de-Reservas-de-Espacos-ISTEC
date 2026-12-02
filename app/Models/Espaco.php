<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Espaco extends Model
{
    protected $table = 'espacos';

    protected $fillable = [
        'edificio',
        'nome',
        'tipo',
        'capacidade',
        'piso',
        'descricao',
        'ativo',
    ];

    protected function casts(): array
    {
        return [
            'ativo' => 'boolean',
            'aprovacao_automatica' => 'boolean',
        ];
    }

    public function gestores(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'espaco_gestores', 'espaco_id', 'utilizador_id');
    }

    public function equipamentos(): HasMany
    {
        return $this->hasMany(Equipamento::class, 'espaco_id');
    }

    /**
     * @return HasMany<Pedido, $this>
     */
    public function reservas(): HasMany
    {
        return $this->hasMany(Pedido::class, 'espaco_id');
    }

    /**
     * Só os espaços que podem ser reservados.
     */
    public function scopeAtivos(Builder $query): void
    {
        $query->where('ativo', true);
    }

    public function getNomeCompletoAttribute(): string
    {
        return $this->edificio.' - '.$this->nome;
    }
}
