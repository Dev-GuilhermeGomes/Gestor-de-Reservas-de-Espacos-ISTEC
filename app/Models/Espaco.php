<?php

namespace App\Models;

use Database\Factories\EspacoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Espaco extends Model
{
    /** @use HasFactory<EspacoFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    public const TIPOS = ['SALA', 'LABORATORIO', 'AUDITORIO', 'ESPACO_ESTUDO'];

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
            'capacidade' => 'integer',
            'piso' => 'integer',
            'ativo' => 'boolean',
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

    public function indisponibilidades(): HasMany
    {
        return $this->hasMany(Indisponibilidade::class, 'espaco_id');
    }

    public function getNomeCompletoAttribute(): string
    {
        return $this->edificio.' - '.$this->nome;
    }
}
