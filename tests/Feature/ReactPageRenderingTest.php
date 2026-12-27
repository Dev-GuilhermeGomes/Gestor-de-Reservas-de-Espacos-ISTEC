<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

#[TestDox('Apresentação das páginas React')]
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

    #[TestDox('Apresenta o ponto de montagem React na página de início de sessão')]
    public function test_login_route_serves_the_react_mount_point(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('<div id="app"></div>', false)
            ->assertSee('auth.login');
    }

    #[TestDox('Apresenta a página personalizada para endereços HTML inexistentes')]
    public function test_unknown_html_route_renders_the_branded_not_found_page(): void
    {
        $this->get('/pagina-inexistente')
            ->assertNotFound()
            ->assertSee('Esta página não foi encontrada')
            ->assertSee('Voltar ao início');
    }

    #[TestDox('Mantém uma resposta 404 em JSON para endereços JSON inexistentes')]
    public function test_unknown_json_route_keeps_a_json_not_found_response(): void
    {
        $this->getJson('/api/pagina-inexistente')
            ->assertNotFound()
            ->assertJsonStructure(['message']);
    }

    #[TestDox('Apresenta a página React de reservas ao utilizador autenticado')]
    public function test_authenticated_user_receives_the_react_reservation_page(): void
    {
        $user = $this->userWithRole('UTILIZADOR');
        $this->createReservationSchema();
        Schema::getConnection()->table('tipos_utilizacao')->insert([
            'codigo' => 'EVENTO',
            'nome' => 'Evento institucional',
            'prioridade' => 1,
        ]);

        $this->actingAs($user)
            ->get('/utilizador/reservar')
            ->assertOk()
            ->assertSee('<div id="app"></div>', false)
            ->assertSee('user.reservation')
            ->assertSee('Evento institucional')
            ->assertSee('Utilizador QA');
    }

    #[TestDox('Impede não administradores de aceder à página React de administração')]
    public function test_non_admin_cannot_access_the_react_admin_page(): void
    {
        $user = $this->userWithRole('GESTOR_ESPACOS');

        $this->actingAs($user)
            ->get('/admin')
            ->assertForbidden();
    }

    #[TestDox('Apresenta a página React de administração ao administrador')]
    public function test_admin_receives_the_react_admin_page(): void
    {
        $user = $this->userWithRole('ADMINISTRADOR');
        $this->createAdminDashboardSchema();

        $this->actingAs($user)
            ->get('/admin')
            ->assertOk()
            ->assertSee('<div id="app"></div>', false)
            ->assertSee('admin.dashboard');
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

    private function createReservationSchema(): void
    {
        Schema::dropIfExists('indisponibilidades');
        Schema::dropIfExists('reservas');
        Schema::dropIfExists('tipos_utilizacao');
        Schema::dropIfExists('espacos');

        Schema::create('espacos', function (Blueprint $table): void {
            $table->id();
            $table->string('edificio');
            $table->string('nome');
            $table->string('tipo');
            $table->unsignedInteger('capacidade');
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });

        Schema::create('tipos_utilizacao', function (Blueprint $table): void {
            $table->id();
            $table->string('codigo');
            $table->string('nome');
            $table->unsignedInteger('prioridade')->default(0);
        });

        Schema::create('reservas', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('espaco_id');
            $table->unsignedBigInteger('tipo_utilizacao_id')->nullable();
            $table->timestamp('inicio');
            $table->timestamp('fim');
            $table->string('estado');
        });

        Schema::create('indisponibilidades', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('espaco_id');
            $table->timestamp('inicio');
            $table->timestamp('fim');
            $table->string('motivo');
        });
    }

    private function createAdminDashboardSchema(): void
    {
        Schema::dropIfExists('reservas');
        Schema::dropIfExists('espacos');
        Schema::dropIfExists('utilizadores');

        Schema::create('utilizadores', function (Blueprint $table): void {
            $table->id();
            $table->string('nome');
            $table->string('email');
            $table->string('password');
            $table->string('perfil');
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });

        Schema::create('espacos', function (Blueprint $table): void {
            $table->id();
            $table->string('edificio');
            $table->string('nome');
            $table->string('tipo');
            $table->unsignedInteger('capacidade');
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });

        Schema::create('reservas', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('espaco_id');
            $table->timestamp('inicio');
            $table->timestamp('fim');
            $table->string('estado');
        });
    }
}
