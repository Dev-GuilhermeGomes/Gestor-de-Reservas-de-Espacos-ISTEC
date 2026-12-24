<?php

namespace Database\Seeders;

use App\Models\Equipamento;
use App\Models\Espaco;
use App\Models\TipoUtilizacao;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Dados de demonstração para experimentar a aplicação e a API em local.
     * Todas as contas usam a palavra-passe "password".
     */
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'admin@istec.test'],
            ['nome' => 'Administrador ISTEC', 'password' => 'password', 'perfil' => 'ADMINISTRADOR', 'ativo' => true],
        );
        $gestor = User::query()->updateOrCreate(
            ['email' => 'gestor@istec.test'],
            ['nome' => 'Gestor de Espaços', 'password' => 'password', 'perfil' => 'GESTOR_ESPACOS', 'ativo' => true],
        );
        User::query()->updateOrCreate(
            ['email' => 'utilizador@istec.test'],
            ['nome' => 'Utilizador de Teste', 'password' => 'password', 'perfil' => 'UTILIZADOR', 'ativo' => true],
        );

        $tipos = [
            ['codigo' => 'AULA', 'nome' => 'Aula', 'prioridade' => 1],
            ['codigo' => 'REUNIAO', 'nome' => 'Reunião', 'prioridade' => 2],
            ['codigo' => 'ESTUDO', 'nome' => 'Estudo', 'prioridade' => 3],
            ['codigo' => TipoUtilizacao::EVENTO, 'nome' => 'Evento institucional', 'prioridade' => 4],
        ];

        foreach ($tipos as $tipo) {
            TipoUtilizacao::query()->updateOrCreate(['codigo' => $tipo['codigo']], $tipo);
        }

        $espacos = [
            ['edificio' => 'Edifício A', 'nome' => 'Sala 1.01', 'tipo' => 'SALA', 'capacidade' => 30, 'piso' => 1],
            ['edificio' => 'Edifício A', 'nome' => 'Laboratório de Redes', 'tipo' => 'LABORATORIO', 'capacidade' => 20, 'piso' => 2],
            ['edificio' => 'Edifício B', 'nome' => 'Auditório', 'tipo' => 'AUDITORIO', 'capacidade' => 120, 'piso' => 0],
            ['edificio' => 'Edifício B', 'nome' => 'Sala de Estudo', 'tipo' => 'ESPACO_ESTUDO', 'capacidade' => 15, 'piso' => 1],
        ];

        foreach ($espacos as $dados) {
            $espaco = Espaco::query()->updateOrCreate(
                ['edificio' => $dados['edificio'], 'nome' => $dados['nome']],
                [...$dados, 'ativo' => true],
            );
            $espaco->gestores()->syncWithoutDetaching([$gestor->id]);
        }

        $auditorio = Espaco::query()->where('nome', 'Auditório')->first();
        Equipamento::query()->firstOrCreate(
            ['espaco_id' => $auditorio->id, 'nome' => 'Projetor'],
            ['reservavel' => false, 'ativo' => true],
        );
        Equipamento::query()->firstOrCreate(
            ['espaco_id' => $auditorio->id, 'nome' => 'Microfone sem fios'],
            ['reservavel' => true, 'ativo' => true],
        );
    }
}
