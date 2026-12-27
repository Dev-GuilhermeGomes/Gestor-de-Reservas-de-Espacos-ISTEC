<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

#[TestDox('API de utilizadores')]
class UtilizadorApiTest extends TestCase
{
    use RefreshDatabase;

    #[TestDox('Devolve um perfil seguro sem expor a palavra-passe nem o segredo 2FA')]
    public function test_authenticated_user_can_read_a_safe_profile(): void
    {
        $utilizador = User::factory()->create([
            'nome' => 'Utilizador de teste',
        ]);

        $this->actingAs($utilizador)
            ->getJson('/api/v1/utilizador')
            ->assertOk()
            ->assertJsonPath('data.nome', 'Utilizador de teste')
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.two_factor_secret');
    }

    #[TestDox('Impede convidados de aceder à API de utilizadores')]
    public function test_guest_cannot_access_user_api(): void
    {
        $this->getJson('/api/v1/utilizadores')->assertUnauthorized();
    }

    #[TestDox('Permite ao administrador criar um utilizador sem expor a palavra-passe')]
    public function test_administrator_can_create_a_user_without_exposing_password(): void
    {
        $admin = User::factory()->create(['perfil' => 'ADMINISTRADOR']);

        $this->actingAs($admin)
            ->postJson('/api/v1/utilizadores', [
                'nome' => 'Nova pessoa',
                'email' => 'nova@example.test',
                'perfil' => 'GESTOR_ESPACOS',
                'password' => 'uma-palavra-passe-segura',
                'password_confirmation' => 'uma-palavra-passe-segura',
            ])
            ->assertCreated()
            ->assertJsonPath('data.nome', 'Nova pessoa')
            ->assertJsonPath('data.perfil', 'GESTOR_ESPACOS')
            ->assertJsonMissingPath('data.password');

        $this->assertDatabaseHas('utilizadores', [
            'email' => 'nova@example.test',
            'perfil' => 'GESTOR_ESPACOS',
        ]);
        $this->assertTrue(Hash::check('uma-palavra-passe-segura', User::query()->where('email', 'nova@example.test')->value('password')));
    }

    #[TestDox('Impede utilizadores comuns de gerir contas')]
    public function test_regular_user_cannot_manage_user_accounts(): void
    {
        $utilizador = User::factory()->create();

        $this->actingAs($utilizador)
            ->getJson('/api/v1/utilizadores')
            ->assertForbidden();

        $this->actingAs($utilizador)
            ->postJson('/api/v1/utilizadores', [])
            ->assertForbidden();
    }

    #[TestDox('Permite ao administrador filtrar utilizadores e consultar totais')]
    public function test_administrator_can_filter_users_and_read_account_totals(): void
    {
        $admin = User::factory()->create([
            'nome' => 'Administrador ISTEC',
            'perfil' => 'ADMINISTRADOR',
        ]);
        User::factory()->create([
            'nome' => 'Ana Gestora',
            'email' => 'ana.gestora@example.test',
            'perfil' => 'GESTOR_ESPACOS',
            'ativo' => true,
        ]);
        User::factory()->create([
            'nome' => 'Bruno Utilizador',
            'email' => 'bruno@example.test',
            'perfil' => 'UTILIZADOR',
            'ativo' => false,
        ]);

        $this->actingAs($admin)
            ->getJson('/api/v1/utilizadores?pesquisa=ana&perfil=GESTOR_ESPACOS&ativo=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nome', 'Ana Gestora')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('resumo.total', 3)
            ->assertJsonPath('resumo.administradores', 1)
            ->assertJsonPath('resumo.gestores', 1)
            ->assertJsonPath('resumo.ativos', 2);
    }

    #[TestDox('Permite ao administrador alterar o perfil e o estado de um utilizador')]
    public function test_administrator_can_change_user_profile_and_active_state(): void
    {
        $admin = User::factory()->create(['perfil' => 'ADMINISTRADOR']);
        $utilizador = User::factory()->create();

        $this->actingAs($admin)
            ->patchJson('/api/v1/utilizadores/'.$utilizador->id, [
                'perfil' => 'GESTOR_ESPACOS',
                'ativo' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.perfil', 'GESTOR_ESPACOS')
            ->assertJsonPath('data.ativo', false);

        $this->assertDatabaseHas('utilizadores', [
            'id' => $utilizador->id,
            'ativo' => false,
        ]);
    }

    #[TestDox('Impede o administrador de desativar a própria conta')]
    public function test_administrator_cannot_deactivate_its_own_account(): void
    {
        $admin = User::factory()->create(['perfil' => 'ADMINISTRADOR']);

        $this->actingAs($admin)
            ->patchJson('/api/v1/utilizadores/'.$admin->id, ['ativo' => false])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Não podes retirar o teu próprio acesso de administrador.');

        $this->assertDatabaseHas('utilizadores', [
            'id' => $admin->id,
            'ativo' => true,
            'perfil' => 'ADMINISTRADOR',
        ]);
    }
}
