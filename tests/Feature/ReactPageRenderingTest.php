<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ReactPageRenderingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropAllTables();

        Schema::create('utilizadores', function (Blueprint $table): void {
            $table->id();
            $table->string('nome');
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->string('perfil');
            $table->boolean('ativo')->default(true);
            $table->text('two_factor_secret')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('espacos', function (Blueprint $table): void {
            $table->id();
            $table->string('edificio');
            $table->string('nome');
            $table->string('tipo');
            $table->unsignedInteger('capacidade');
            $table->unsignedInteger('piso')->nullable();
            $table->text('descricao')->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestamps();
            $table->unique(['edificio', 'nome']);
        });

        Schema::create('espaco_gestores', function (Blueprint $table): void {
            $table->unsignedBigInteger('espaco_id');
            $table->unsignedBigInteger('utilizador_id');
            $table->primary(['espaco_id', 'utilizador_id']);
        });
    }

    public function test_login_route_serves_the_react_mount_point(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('<div id="app"></div>', false)
            ->assertSee('auth.login');
    }

    public function test_authenticated_user_receives_the_react_reservation_page(): void
    {
        $user = $this->userWithRole('UTILIZADOR');

        $this->actingAs($user)
            ->get('/utilizador/reservar')
            ->assertOk()
            ->assertSee('<div id="app"></div>', false)
            ->assertSee('user.reservation')
            ->assertSee('Utilizador QA');
    }

    public function test_non_admin_cannot_access_the_react_admin_page(): void
    {
        $user = $this->userWithRole('GESTOR_ESPACOS');

        $this->actingAs($user)
            ->get('/admin')
            ->assertForbidden();
    }

    public function test_admin_receives_the_react_admin_page(): void
    {
        $user = $this->userWithRole('ADMINISTRADOR');

        $this->actingAs($user)
            ->get('/admin')
            ->assertOk()
            ->assertSee('<div id="app"></div>', false)
            ->assertSee('admin');
    }

    private function userWithRole(string $role): User
    {
        $user = new User;

        $user->forceFill([
            'id' => 1,
            'nome' => 'Utilizador QA',
            'email' => 'qa@example.test',
            'perfil' => $role,
            'ativo' => true,
        ]);

        return $user;
    }
}
