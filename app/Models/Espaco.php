<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Espaco extends Model
{
    protected function casts(): array
    {
        return [
            'ativo' => 'boolean',
            'aprovacao_automatica' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Reserva, $this>
     */
    public function reservas(): HasMany
    {
        return $this->hasMany(Reserva::class, 'espaco_id');
    }

    /**
     * Só os espaços que podem ser reservados.
     */
    public function scopeAtivos(Builder $query): void
    {
        $query->where('ativo', true);
    }
}
