<?php

namespace Tests\Feature;

use App\Models\Equipamento;
use App\Models\Espaco;
use App\Models\Pedido;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

#[TestDox('Gestão de administração')]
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
            $table->unsignedInteger('piso')->nullable();
            $table->text('descricao')->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });

        Schema::create('equipamentos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('espaco_id');
            $table->string('nome');
            $table->text('descricao')->nullable();
            $table->boolean('reservavel')->default(false);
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
            $table->timestamps();
        });

        Schema::create('registos_auditoria', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('utilizador_id')->nullable();
            $table->string('acao', 60);
            $table->string('entidade', 60);
            $table->unsignedBigInteger('entidade_id')->nullable();
            $table->text('detalhes')->nullable();
            $table->timestamp('ocorrido_em')->useCurrent();
        });
    }

    #[TestDox('Impede utilizadores sem perfil de administrador de aceder à gestão')]
    public function test_non_admin_cannot_access_admin_management_routes(): void
    {
        $user = $this->createUser('GESTOR_ESPACOS');

        $this->actingAs($user)
            ->get('/admin/espacos')
            ->assertForbidden();
    }

    #[TestDox('Permite criar um espaço e regista a ação na auditoria')]
    public function test_admin_can_create_a_space_and_it_is_audited(): void
    {
        $admin = $this->createUser('ADMINISTRADOR');

        $this->actingAs($admin)
            ->post('/admin/espacos', [
                'edificio' => 'ISTEC',
                'nome' => 'Auditório A',
                'tipo' => 'AUDITORIO',
                'capacidade' => 80,
                'piso' => 1,
                'descricao' => 'Auditório principal',
            ])
            ->assertRedirect('/admin/espacos')
            ->assertSessionHas('sucesso', 'Espaço criado.');

        $this->assertDatabaseHas('espacos', [
            'nome' => 'Auditório A',
            'ativo' => true,
        ]);
        $this->assertDatabaseHas('registos_auditoria', [
            'utilizador_id' => $admin->id,
            'acao' => 'criar',
            'entidade' => 'espaco',
        ]);
    }

    #[TestDox('Apresenta as páginas de administração a partir do painel')]
    public function test_admin_dashboard_links_render_all_administration_screens(): void
    {
        $admin = $this->createUser('ADMINISTRADOR');

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertSee('admin.dashboard');

        $this->get('/admin/espacos')->assertOk()->assertSee('admin.spaces');
        $this->get('/admin/espacos/criar')->assertOk()->assertSee('admin.create-space');
        $this->get('/admin/equipamentos')->assertOk()->assertSee('admin.equipment');
        $this->get('/admin/utilizadores')->assertOk()->assertSee('admin.users');
        $this->get('/admin/relatorios')->assertOk()->assertSee('admin.reports');
        $this->get('/admin/exportar')->assertOk()->assertSee('admin.export');
        $this->get('/admin/auditoria')->assertOk()->assertSee('admin.audit');
        $this->get('/gestor/ocupacao')->assertOk()->assertSee('manager.occupancy');
    }

    #[TestDox('Desativa um espaço sem eliminar as reservas existentes')]
    public function test_admin_confirms_space_deactivation_without_deleting_existing_reservations(): void
    {
        $admin = $this->createUser('ADMINISTRADOR');
        $requester = $this->createUser('UTILIZADOR', 'requester@example.test');
        $space = $this->createSpace();
        Pedido::query()->create([
            'utilizador_id' => $requester->id,
            'espaco_id' => $space->id,
            'inicio' => now()->addDays(2),
            'fim' => now()->addDays(2)->addHour(),
            'participantes' => 2,
            'motivo' => 'Reserva existente',
            'estado' => 'APROVADA',
        ]);

        $this->actingAs($admin)
            ->get('/admin/espacos/'.$space->id.'/desativar')
            ->assertOk()
            ->assertSee('admin.deactivate-space')
            ->assertSee('reservasAtivas');

        $this->patch('/admin/espacos/'.$space->id.'/desativar')
            ->assertRedirect('/admin/espacos')
            ->assertSessionHas('sucesso', 'Espaço desativado.');

        $this->assertDatabaseHas('espacos', [
            'id' => $space->id,
            'ativo' => false,
        ]);
        $this->assertDatabaseHas('reservas', [
            'espaco_id' => $space->id,
            'estado' => 'APROVADA',
        ]);
    }

    #[TestDox('Permite alterar se um equipamento está ativo e se pode ser reservado')]
    public function test_admin_can_change_equipment_reservability_and_active_status(): void
    {
        $admin = $this->createUser('ADMINISTRADOR');
        $equipment = Equipamento::query()->create([
            'espaco_id' => $this->createSpace()->id,
            'nome' => 'Projetor',
            'reservavel' => false,
            'ativo' => true,
        ]);

        $this->actingAs($admin)
            ->patch('/admin/equipamentos/'.$equipment->id, [
                'nome' => 'Projetor atualizado',
                'descricao' => 'Projetor da sala',
                'reservavel' => '1',
                'ativo' => '0',
            ])
            ->assertRedirect('/admin/equipamentos');

        $this->assertDatabaseHas('equipamentos', [
            'id' => $equipment->id,
            'nome' => 'Projetor atualizado',
            'reservavel' => true,
            'ativo' => false,
        ]);
    }

    #[TestDox('Permite adicionar equipamento a um espaço ativo')]
    public function test_admin_can_add_an_equipment_to_an_active_space(): void
    {
        $admin = $this->createUser('ADMINISTRADOR');
        $space = $this->createSpace();

        $this->actingAs($admin)
            ->post('/admin/equipamentos', [
                'espaco_id' => $space->id,
                'nome' => 'Projetor',
                'descricao' => 'Projetor portátil',
                'reservavel' => '1',
            ])
            ->assertRedirect('/admin/equipamentos');

        $this->assertDatabaseHas('equipamentos', [
            'espaco_id' => $space->id,
            'nome' => 'Projetor',
            'reservavel' => true,
            'ativo' => true,
        ]);
    }

    #[TestDox('Permite alterar o perfil e o estado de um utilizador')]
    public function test_admin_can_update_user_role_and_status(): void
    {
        $admin = $this->createUser('ADMINISTRADOR');
        $user = $this->createUser('UTILIZADOR', 'target@example.test');

        $this->actingAs($admin)
            ->patch('/admin/utilizadores/'.$user->id, [
                'perfil' => 'GESTOR_ESPACOS',
                'ativo' => '1',
            ])
            ->assertRedirect('/admin/utilizadores');

        $this->assertDatabaseHas('utilizadores', [
            'id' => $user->id,
            'perfil' => 'GESTOR_ESPACOS',
            'ativo' => true,
        ]);
    }

    #[TestDox('Impede o administrador de desativar a própria conta')]
    public function test_admin_cannot_deactivate_their_own_account(): void
    {
        $admin = $this->createUser('ADMINISTRADOR');

        $this->actingAs($admin)
            ->patch('/admin/utilizadores/'.$admin->id, [
                'perfil' => 'ADMINISTRADOR',
                'ativo' => '0',
            ])
            ->assertSessionHasErrors('ativo');

        $this->assertDatabaseHas('utilizadores', [
            'id' => $admin->id,
            'perfil' => 'ADMINISTRADOR',
            'ativo' => true,
        ]);
    }

    #[TestDox('Filtra o relatório de reservas pelo intervalo de datas')]
    public function test_admin_report_filters_reservations_by_date_range_and_state(): void
    {
        $admin = $this->createUser('ADMINISTRADOR');
        $user = $this->createUser('UTILIZADOR', 'report-user@example.test');
        $space = $this->createSpace();
        Pedido::query()->create([
            'utilizador_id' => $user->id,
            'espaco_id' => $space->id,
            'inicio' => '2026-12-10 10:00:00',
            'fim' => '2026-12-10 11:00:00',
            'participantes' => 2,
            'motivo' => 'Dentro do período',
            'estado' => 'APROVADA',
        ]);
        Pedido::query()->create([
            'utilizador_id' => $user->id,
            'espaco_id' => $space->id,
            'inicio' => '2026-11-10 10:00:00',
            'fim' => '2026-11-10 11:00:00',
            'participantes' => 2,
            'motivo' => 'Fora do período',
            'estado' => 'PENDENTE',
        ]);

        $this->actingAs($admin)
            ->get('/admin/relatorios?inicio=2026-12-01&fim=2026-12-31')
            ->assertOk()
            ->assertSee('admin.reports')
            ->assertSee('totalReservas\\u0022:1', false)
            ->assertSee('APROVADA')
            ->assertDontSee('Fora do período');
    }

    #[TestDox('Exporta reservas em CSV e regista a exportação na auditoria')]
    public function test_admin_can_export_reservations_as_csv_and_export_is_audited(): void
    {
        $admin = $this->createUser('ADMINISTRADOR');
        $user = $this->createUser('UTILIZADOR', 'csv-user@example.test');
        $space = $this->createSpace();
        Pedido::query()->create([
            'utilizador_id' => $user->id,
            'espaco_id' => $space->id,
            'inicio' => now()->addDays(2),
            'fim' => now()->addDays(2)->addHour(),
            'participantes' => 3,
            'motivo' => '=SUM(1,1)',
            'estado' => 'APROVADA',
        ]);

        $response = $this->actingAs($admin)
            ->get('/admin/exportar/csv?tipo=reservas')
            ->assertOk()
            ->assertDownload();

        $this->assertStringContainsString('ISTEC', $response->streamedContent());
        $this->assertStringContainsString("'=SUM(1,1)", $response->streamedContent());
        $this->assertDatabaseHas('registos_auditoria', [
            'utilizador_id' => $admin->id,
            'acao' => 'exportar',
            'entidade' => 'reservas',
        ]);
    }

    #[TestDox('Apresenta os registos de auditoria')]
    public function test_admin_can_view_audit_records(): void
    {
        $admin = $this->createUser('ADMINISTRADOR');
        DB::table('registos_auditoria')->insert([
            'utilizador_id' => $admin->id,
            'acao' => 'desativar',
            'entidade' => 'espaco',
            'entidade_id' => 10,
            'detalhes' => '{"nome":"Sala A"}',
            'ocorrido_em' => now(),
        ]);

        $this->actingAs($admin)
            ->get('/admin/auditoria')
            ->assertOk()
            ->assertSee('admin.audit')
            ->assertSee('Sala A')
            ->assertSee('desativar');
    }

    private function createUser(string $role, string $email = 'admin@example.test'): User
    {
        return User::query()->create([
            'nome' => 'Utilizador de teste',
            'email' => $email,
            'password' => 'password',
            'perfil' => $role,
            'ativo' => true,
        ]);
    }

    private function createSpace(): Espaco
    {
        return Espaco::query()->create([
            'edificio' => 'ISTEC',
            'nome' => 'Sala de teste',
            'tipo' => 'SALA',
            'capacidade' => 20,
            'ativo' => true,
        ]);
    }
}
