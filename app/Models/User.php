<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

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
            'data_nascimento' => 'date',
            'ativo' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    // a tabela não tem remember_token
    public function getRememberTokenName()
    {
        return '';
    }

    public function eAdministrador(): bool
    {
        return $this->perfil === 'ADMINISTRADOR';
    }
}
