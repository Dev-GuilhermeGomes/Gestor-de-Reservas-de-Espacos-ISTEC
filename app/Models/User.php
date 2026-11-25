<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    protected $table = 'utilizadores';

    protected $fillable = ['nome', 'email', 'password', 'perfil', 'ativo'];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'ativo' => 'boolean'];
    }

    /**
     * A tabela utilizadores não tem a coluna remember_token, por isso o "lembrar-me" fica desligado.
     */
    public function getRememberTokenName(): string
    {
        return '';
    }

    /**
     * @return HasMany<Reserva, $this>
     */
    public function reservas(): HasMany
    {
        return $this->hasMany(Reserva::class, 'utilizador_id');
    }
}
