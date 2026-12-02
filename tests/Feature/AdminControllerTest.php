<?php

namespace Tests\Feature;

use App\Models\Espaco;
use App\Models\Pedido;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminControllerTest extends TestCase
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
            $table->string('perfil')->default('UTILIZADOR');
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

        Schema::create('equipamentos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('espaco_id')->nullable();
            $table->string('nome');
            $table->text('descricao')->nullable();
            $table->boolean('reservavel')->default(true);
            $table->boolean('ativo')->default(true);
        });

        Schema::create('reservas', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('utilizador_id');
            $table->unsignedBigInteger('espaco_id');
            $table->unsignedBigInteger('tipo_utilizacao_id')->nullable();
            $table->timestamp('inicio');
            $table->timestamp('fim');
            $table->unsignedInteger('participantes')->default(1);
            $table->text('motivo')->nullable();
            $table->string('estado');
            $table->unsignedBigInteger('decidido_por')->nullable();
            $table->timestamp('decidido_em')->nullable();
            $table->text('justificacao_decisao')->nullable();
            $table->timestamps();
        });

        Schema::create('registos_auditoria', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('utilizador_id')->nullable();
            $table->string('acao', 60);
            $table->string('entidade', 60);
            $table->unsignedBigInteger('entidade_id')->nullable();
            $table->json('detalhes')->nullable();
            $table->timestamp('ocorrido_em')->useCurrent();
        });
    }

    public function test_admin_spaces_page_displays_the_react_admin_component(): void
    {
        $admin = $this->createUser('Administrador', 'admin@example.test', 'ADMINISTRADOR');

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertSee('<div id="app"></div>', false)
            ->assertSee('admin.spaces');
    }

    public function test_admin_can_open_each_management_screen(): void
    {
        $admin = $this->createUser('Administrador', 'admin@example.test', 'ADMINISTRADOR');

        foreach ([
            '/admin/equipamentos' => 'admin.equipment',
            '/admin/utilizadores' => 'admin.users',
            '/admin/ocupacao' => 'admin.occupancy',
            '/admin/relatorios' => 'admin.reports',
            '/admin/exportacao' => 'admin.export',
            '/admin/auditoria' => 'admin.audit',
        ] as $path => $component) {
            $this->actingAs($admin)
                ->get($path)
                ->assertOk()
                ->assertSee($component);
        }
    }

    public function test_admin_can_create_a_space_and_write_an_audit_record(): void
    {
        $admin = $this->createUser('Administrador', 'admin@example.test', 'ADMINISTRADOR');
        $manager = $this->createUser('Gestor', 'gestor@example.test', 'GESTOR_ESPACOS');

        $response = $this->actingAs($admin)->post('/admin/espacos', [
            'edificio' => 'Edifício Central',
            'nome' => 'Sala de Reuniões A',
            'tipo' => 'SALA',
            'capacidade' => 12,
            'piso' => 2,
            'descricao' => 'Projetor e mesa em U',
            'ativo' => '1',
            'responsavel_id' => $manager->id,
        ]);

        $response->assertRedirect('/admin/espacos?editar=1');
        $this->assertDatabaseHas('espacos', [
            'id' => 1,
            'nome' => 'Sala de Reuniões A',
            'ativo' => true,
        ]);
        $this->assertDatabaseHas('espaco_gestores', [
            'espaco_id' => 1,
            'utilizador_id' => $manager->id,
        ]);
        $this->assertDatabaseHas('registos_auditoria', [
            'entidade' => 'ESPACO',
            'entidade_id' => 1,
            'acao' => 'CRIOU',
        ]);
    }

    public function test_deactivating_a_space_preserves_its_reservation_history(): void
    {
        $admin = $this->createUser('Administrador', 'admin@example.test', 'ADMINISTRADOR');
        $requester = $this->createUser('Utilizador', 'utilizador@example.test', 'UTILIZADOR');
        $space = $this->createSpace();
        $reservation = Pedido::query()->create([
            'utilizador_id' => $requester->id,
            'espaco_id' => $space->id,
            'inicio' => now()->addDay(),
            'fim' => now()->addDay()->addHour(),
            'participantes' => 2,
            'motivo' => 'Reunião de projeto',
            'estado' => 'APROVADA',
        ]);

        $response = $this->actingAs($admin)->post('/admin/espacos/'.$space->id.'/desativar');

        $response->assertRedirect('/admin/espacos/'.$space->id.'/historico');
        $this->assertDatabaseHas('espacos', ['id' => $space->id, 'ativo' => false]);
        $this->assertDatabaseHas('reservas', ['id' => $reservation->id, 'espaco_id' => $space->id]);
    }

    public function test_deactivated_space_cannot_be_used_to_approve_a_reservation(): void
    {
        $manager = $this->createUser('Gestor', 'gestor@example.test', 'GESTOR_ESPACOS');
        $requester = $this->createUser('Utilizador', 'utilizador@example.test', 'UTILIZADOR');
        $space = $this->createSpace();
        $space->update(['ativo' => false]);
        $space->gestores()->attach($manager->id);
        $reservation = Pedido::query()->create([
            'utilizador_id' => $requester->id,
            'espaco_id' => $space->id,
            'inicio' => now()->addDays(2),
            'fim' => now()->addDays(2)->addHour(),
            'participantes' => 2,
            'motivo' => 'Reunião de projeto',
            'estado' => 'RECUSADA',
        ]);

        $this->actingAs($manager)
            ->from('/gestor/pedidos/'.$reservation->id.'/editar')
            ->put('/gestor/pedidos/'.$reservation->id, [
                'espaco_id' => $space->id,
                'inicio' => now()->addDays(2)->format('Y-m-d H:i:s'),
                'fim' => now()->addDays(2)->addHour()->format('Y-m-d H:i:s'),
                'estado' => 'APROVADA',
                'justificacao_decisao' => 'Reserva aprovada',
            ])
            ->assertSessionHasErrors('espaco_id');

        $this->assertDatabaseHas('reservas', ['id' => $reservation->id, 'estado' => 'RECUSADA']);
    }

    public function test_admin_cannot_create_a_space_with_zero_capacity(): void
    {
        $admin = $this->createUser('Administrador', 'admin@example.test', 'ADMINISTRADOR');

        $this->actingAs($admin)
            ->from('/admin/espacos')
            ->post('/admin/espacos', [
                'edificio' => 'Edifício Central',
                'nome' => 'Sala inválida',
                'tipo' => 'SALA',
                'capacidade' => 0,
                'ativo' => '1',
            ])
            ->assertSessionHasErrors('capacidade');

        $this->assertDatabaseMissing('espacos', ['nome' => 'Sala inválida']);
    }

    public function test_admin_cannot_register_duplicate_space_names_in_the_same_building(): void
    {
        $admin = $this->createUser('Administrador', 'admin@example.test', 'ADMINISTRADOR');
        $this->createSpace();

        $this->actingAs($admin)
            ->from('/admin/espacos')
            ->post('/admin/espacos', [
                'edificio' => 'Edifício Central',
                'nome' => 'Sala de Teste',
                'tipo' => 'SALA',
                'capacidade' => 12,
                'ativo' => '1',
            ])
            ->assertSessionHasErrors('nome');

        $this->assertDatabaseCount('espacos', 1);
    }

    public function test_last_active_admin_cannot_be_demoted(): void
    {
        $admin = $this->createUser('Administrador', 'admin@example.test', 'ADMINISTRADOR');

        $this->actingAs($admin)
            ->from('/admin/utilizadores?editar='.$admin->id)
            ->put('/admin/utilizadores/'.$admin->id, [
                'perfil' => 'GESTOR_ESPACOS',
                'ativo' => '1',
            ])
            ->assertSessionHasErrors('perfil');

        $this->assertDatabaseHas('utilizadores', [
            'id' => $admin->id,
            'perfil' => 'ADMINISTRADOR',
            'ativo' => true,
        ]);
    }

    public function test_admin_can_demote_an_admin_while_another_active_admin_remains(): void
    {
        $admin = $this->createUser('Administrador', 'admin@example.test', 'ADMINISTRADOR');
        $otherAdmin = $this->createUser('Outro administrador', 'outro@example.test', 'ADMINISTRADOR');

        $this->actingAs($admin)
            ->put('/admin/utilizadores/'.$otherAdmin->id, [
                'perfil' => 'GESTOR_ESPACOS',
                'ativo' => '1',
            ])
            ->assertRedirect('/admin/utilizadores?editar='.$otherAdmin->id);

        $this->assertDatabaseHas('utilizadores', [
            'id' => $otherAdmin->id,
            'perfil' => 'GESTOR_ESPACOS',
            'ativo' => true,
        ]);
    }

    public function test_admin_can_create_an_equipment_and_audit_the_change(): void
    {
        $admin = $this->createUser('Administrador', 'admin@example.test', 'ADMINISTRADOR');
        $space = $this->createSpace();

        $response = $this->actingAs($admin)->post('/admin/equipamentos', [
            'nome' => 'Projetor Epson',
            'descricao' => 'Projetor de sala',
            'espaco_id' => $space->id,
            'reservavel' => '1',
            'ativo' => '1',
        ]);

        $response->assertRedirect('/admin/equipamentos?editar=1');
        $this->assertDatabaseHas('equipamentos', [
            'nome' => 'Projetor Epson',
            'espaco_id' => $space->id,
            'reservavel' => true,
            'ativo' => true,
        ]);
        $this->assertDatabaseHas('registos_auditoria', [
            'entidade' => 'EQUIPAMENTO',
            'acao' => 'CRIOU',
        ]);
    }

    public function test_admin_can_create_a_user_without_auditing_the_password(): void
    {
        $admin = $this->createUser('Administrador', 'admin@example.test', 'ADMINISTRADOR');

        $response = $this->actingAs($admin)->post('/admin/utilizadores', [
            'nome' => 'Nova Gestora',
            'email' => 'nova@example.test',
            'password' => 'password1234',
            'perfil' => 'GESTOR_ESPACOS',
        ]);

        $response->assertRedirect('/admin/utilizadores?editar=2');
        $user = User::query()->where('email', 'nova@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('password1234', $user->password));
        $this->assertDatabaseHas('registos_auditoria', [
            'entidade' => 'UTILIZADOR',
            'entidade_id' => $user->id,
            'acao' => 'CRIOU',
        ]);

        $audit = DB::table('registos_auditoria')->where('entidade_id', $user->id)->first();
        $this->assertStringNotContainsString('password1234', $audit->detalhes);
    }

    public function test_admin_can_export_csv_with_utf8_bom(): void
    {
        $admin = $this->createUser('Administrador', 'admin@example.test', 'ADMINISTRADOR');
        $this->createSpace();

        $response = $this->actingAs($admin)->get('/admin/exportar/espacos');

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringStartsWith("\xEF\xBB\xBF", $response->streamedContent());
        $this->assertStringContainsString('Sala de Teste', $response->streamedContent());
    }

    public function test_occupancy_report_calculates_reserved_hours_over_available_hours(): void
    {
        $admin = $this->createUser('Administrador', 'admin@example.test', 'ADMINISTRADOR');
        $requester = $this->createUser('Utilizador', 'utilizador@example.test', 'UTILIZADOR');
        $space = $this->createSpace();
        Pedido::query()->create([
            'utilizador_id' => $requester->id,
            'espaco_id' => $space->id,
            'inicio' => '2025-01-01 10:00:00',
            'fim' => '2025-01-01 12:00:00',
            'participantes' => 2,
            'motivo' => 'Reunião de projeto',
            'estado' => 'APROVADA',
        ]);

        $this->actingAs($admin)
            ->get('/admin/relatorios?inicio=2025-01-01&fim=2025-01-01')
            ->assertOk()
            ->assertSee('admin.reports')
            ->assertSee('8.3');
    }

    public function test_unknown_page_returns_the_custom_404_view(): void
    {
        $this->get('/pagina-inexistente')
            ->assertNotFound()
            ->assertSee('Erro 404')
            ->assertSee('Página não encontrada');
    }

    private function createUser(string $name, string $email, string $profile): User
    {
        return User::query()->create([
            'nome' => $name,
            'email' => $email,
            'password' => 'password1234',
            'perfil' => $profile,
            'ativo' => true,
        ]);
    }

    private function createSpace(): Espaco
    {
        return Espaco::query()->create([
            'edificio' => 'Edifício Central',
            'nome' => 'Sala de Teste',
            'tipo' => 'SALA',
            'capacidade' => 20,
            'piso' => 1,
            'ativo' => true,
        ]);
    }
}
