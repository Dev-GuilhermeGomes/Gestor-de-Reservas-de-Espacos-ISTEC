<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    use HasFactory;

    protected $table = 'utilizadores';

    protected $fillable = [
        'nome',
        'email',
        'password',
        'perfil',
        'ativo',
        'two_factor_secret',
        'two_factor_confirmed_at',
    ];

    protected $hidden = ['password', 'two_factor_secret'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'ativo' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * A tabela utilizadores não tem a coluna remember_token, por isso o "lembrar-me" fica desligado.
     */
    public function getRememberTokenName(): string
    {
        return '';
    }

    /**
     * @return HasMany<Pedido, $this>
     */
    public function reservas(): HasMany
    {
        return $this->hasMany(Pedido::class, 'utilizador_id');
    }
}
