<?php

namespace Tests\Feature;

use App\Models\Espaco;
use App\Models\Pedido;
use App\Models\User;
use App\Notifications\ReservationDecision;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

#[TestDox('Gestão e auditoria de reservas')]
class GestorControllerAuditTest extends TestCase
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
        });

        Schema::create('espaco_gestores', function (Blueprint $table): void {
            $table->unsignedBigInteger('espaco_id');
            $table->unsignedBigInteger('utilizador_id');
        });

        Schema::create('tipos_utilizacao', function (Blueprint $table): void {
            $table->id();
            $table->string('codigo');
            $table->string('nome');
            $table->unsignedInteger('prioridade')->default(0);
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

        Schema::create('indisponibilidades', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('espaco_id');
            $table->timestamp('inicio');
            $table->timestamp('fim');
            $table->string('motivo');
            $table->unsignedBigInteger('criado_por')->nullable();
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

    #[TestDox('Impede recusar uma reserva que já não está pendente nem aprovada')]
    public function test_refusal_rejects_a_reservation_that_is_not_approved(): void
    {
        ['manager' => $manager, 'reservation' => $reservation] = $this->createDecisionContext('RECUSADA');

        $response = $this->actingAs($manager)
            ->post('/gestor/pedidos/'.$reservation->id.'/recusar', [
                'justificacao_decisao' => 'Motivo atualizado',
            ]);

        $this->assertDatabaseHas('reservas', [
            'id' => $reservation->id,
            'estado' => 'RECUSADA',
        ]);
        $response->assertNotFound();
    }

    #[TestDox('Permite editar uma reserva recusada e aprová-la novamente')]
    public function test_refused_reservation_can_be_edited_and_approved_again(): void
    {
        ['manager' => $manager, 'space' => $space, 'reservation' => $reservation] = $this->createDecisionContext('RECUSADA');

        $this->actingAs($manager)
            ->put('/gestor/pedidos/'.$reservation->id, [
                'espaco_id' => $space->id,
                'inicio' => now()->addDays(2)->format('Y-m-d H:i:s'),
                'fim' => now()->addDays(2)->addHour()->format('Y-m-d H:i:s'),
                'estado' => 'APROVADA',
                'justificacao_decisao' => 'Revisão da decisão',
            ])
            ->assertRedirect('/gestor?estado=APROVADA');

        $this->assertDatabaseHas('reservas', [
            'id' => $reservation->id,
            'estado' => 'APROVADA',
        ]);
    }

    #[TestDox('Permite aprovar uma reserva pendente')]
    public function test_pending_reservation_can_be_approved(): void
    {
        ['manager' => $manager, 'space' => $space, 'reservation' => $reservation] = $this->createDecisionContext('PENDENTE');

        $response = $this->actingAs($manager)
            ->put('/gestor/pedidos/'.$reservation->id, [
                'espaco_id' => $space->id,
                'inicio' => now()->addDays(2)->format('Y-m-d H:i:s'),
                'fim' => now()->addDays(2)->addHour()->format('Y-m-d H:i:s'),
                'estado' => 'APROVADA',
                'justificacao_decisao' => 'Reserva aprovada',
            ]);

        $this->assertDatabaseHas('reservas', [
            'id' => $reservation->id,
            'estado' => 'APROVADA',
        ]);
        $response->assertRedirect('/gestor?estado=APROVADA');
    }

    #[TestDox('Impede aprovar uma reserva que se sobreponha a outro pedido pendente')]
    public function test_manager_cannot_approve_a_reservation_that_overlaps_another_pending_request(): void
    {
        [
            'manager' => $manager,
            'requester' => $requester,
            'space' => $space,
            'reservation' => $reservation,
        ] = $this->createDecisionContext('PENDENTE');

        Pedido::create([
            'utilizador_id' => $requester->id,
            'espaco_id' => $space->id,
            'inicio' => $reservation->inicio,
            'fim' => $reservation->fim,
            'participantes' => 2,
            'motivo' => 'Outro pedido pendente',
            'estado' => 'PENDENTE',
        ]);

        $this->actingAs($manager)
            ->put('/gestor/pedidos/'.$reservation->id, [
                'espaco_id' => $space->id,
                'inicio' => $reservation->inicio->format('Y-m-d H:i:s'),
                'fim' => $reservation->fim->format('Y-m-d H:i:s'),
                'estado' => 'APROVADA',
                'justificacao_decisao' => 'Reserva aprovada',
            ])
            ->assertSessionHasErrors([
                'espaco_id' => 'Já existe um pedido ou uma reserva nesse período.',
            ]);

        $this->assertDatabaseHas('reservas', [
            'id' => $reservation->id,
            'estado' => 'PENDENTE',
        ]);
    }

    #[TestDox('Rejeita a aprovação de uma reserva passada')]
    public function test_approving_a_past_reservation_is_rejected(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 25)->setTime(12, 0));
        ['manager' => $manager, 'space' => $space, 'reservation' => $reservation] = $this->createDecisionContext('RECUSADA');

        $this->actingAs($manager)
            ->put('/gestor/pedidos/'.$reservation->id, [
                'espaco_id' => $space->id,
                'inicio' => now()->subDay()->format('Y-m-d H:i:s'),
                'fim' => now()->subDay()->addHour()->format('Y-m-d H:i:s'),
                'estado' => 'APROVADA',
                'justificacao_decisao' => 'Reserva aprovada',
            ])
            ->assertSessionHasErrors('inicio');
    }

    #[TestDox('Envia ao requerente uma notificação com a decisão')]
    public function test_decision_sends_a_notification_to_the_requester(): void
    {
        Notification::fake();
        ['manager' => $manager, 'requester' => $requester, 'reservation' => $reservation] = $this->createDecisionContext();

        $this->actingAs($manager)
            ->post('/gestor/pedidos/'.$reservation->id.'/recusar', [
                'justificacao_decisao' => 'Sala indisponível',
            ]);

        Notification::assertSentTo(
            $requester,
            ReservationDecision::class,
            fn (ReservationDecision $notification): bool => $notification->estado === 'RECUSADA'
                && $notification->justificacao === 'Sala indisponível',
        );
    }

    #[TestDox('Regista a decisão do gestor na auditoria')]
    public function test_decision_creates_an_audit_record(): void
    {
        ['manager' => $manager, 'reservation' => $reservation] = $this->createDecisionContext();

        $this->actingAs($manager)
            ->post('/gestor/pedidos/'.$reservation->id.'/recusar', [
                'justificacao_decisao' => 'Sala indisponível',
            ]);

        $this->assertDatabaseHas('registos_auditoria', [
            'utilizador_id' => $manager->id,
            'acao' => 'recusar',
            'entidade' => 'reserva',
            'entidade_id' => $reservation->id,
        ]);
    }

    #[TestDox('Apresenta a página de pedidos do gestor')]
    public function test_manager_requests_route_serves_the_react_page(): void
    {
        ['manager' => $manager] = $this->createDecisionContext();

        $this->actingAs($manager)
            ->get('/gestor')
            ->assertOk()
            ->assertSee('<div id="app"></div>', false)
            ->assertSee('manager.requests');
    }

    #[TestDox('Lista apenas eventos dos espaços geridos pelo gestor')]
    public function test_manager_events_tab_lists_only_events_from_managed_spaces(): void
    {
        ['manager' => $manager, 'requester' => $requester, 'space' => $space] = $this->createDecisionContext('PENDENTE');
        $eventTypeId = DB::table('tipos_utilizacao')->insertGetId([
            'codigo' => 'EVENTO',
            'nome' => 'Evento institucional',
            'prioridade' => 1,
        ]);
        $regularTypeId = DB::table('tipos_utilizacao')->insertGetId([
            'codigo' => 'REUNIAO',
            'nome' => 'Reunião',
            'prioridade' => 2,
        ]);

        Pedido::create([
            'utilizador_id' => $requester->id,
            'espaco_id' => $space->id,
            'tipo_utilizacao_id' => $eventTypeId,
            'inicio' => now()->addDays(3),
            'fim' => now()->addDays(10),
            'participantes' => 20,
            'motivo' => 'Evento institucional de uma semana',
            'estado' => 'PENDENTE',
        ]);
        Pedido::create([
            'utilizador_id' => $requester->id,
            'espaco_id' => $space->id,
            'tipo_utilizacao_id' => $regularTypeId,
            'inicio' => now()->addDays(4),
            'fim' => now()->addDays(4)->addHour(),
            'participantes' => 4,
            'motivo' => 'Reunião normal',
            'estado' => 'PENDENTE',
        ]);
        $otherSpace = Espaco::create([
            'edificio' => 'ISTEC',
            'nome' => 'Sala não gerida',
            'tipo' => 'SALA',
            'capacidade' => 20,
            'ativo' => true,
        ]);
        Pedido::create([
            'utilizador_id' => $requester->id,
            'espaco_id' => $otherSpace->id,
            'tipo_utilizacao_id' => $eventTypeId,
            'inicio' => now()->addDays(5),
            'fim' => now()->addDays(12),
            'participantes' => 10,
            'motivo' => 'Evento de espaço não gerido',
            'estado' => 'PENDENTE',
        ]);

        $this->actingAs($manager)
            ->get('/gestor')
            ->assertOk()
            ->assertSee('manager.requests')
            ->assertSee('Evento institucional de uma semana');

        $this->actingAs($manager)
            ->get('/gestor?tipo=EVENTO')
            ->assertOk()
            ->assertSee('manager.requests')
            ->assertSee('Evento institucional de uma semana')
            ->assertDontSee('Reunião normal')
            ->assertDontSee('Evento de espaço não gerido');
    }

    #[TestDox('Permite recusar uma reserva pendente')]
    public function test_pending_reservation_can_be_rejected(): void
    {
        ['manager' => $manager, 'reservation' => $reservation] = $this->createDecisionContext('PENDENTE');

        $this->actingAs($manager)
            ->post('/gestor/pedidos/'.$reservation->id.'/recusar', [
                'justificacao_decisao' => 'O evento não pode ocorrer nesse período.',
            ])
            ->assertRedirect('/gestor?estado=RECUSADA');

        $this->assertDatabaseHas('reservas', [
            'id' => $reservation->id,
            'estado' => 'RECUSADA',
        ]);
    }

    #[TestDox('Exige uma justificação para recusar uma reserva')]
    public function test_refusing_a_reservation_requires_a_justification(): void
    {
        ['manager' => $manager, 'reservation' => $reservation] = $this->createDecisionContext('PENDENTE');

        $this->actingAs($manager)
            ->post('/gestor/pedidos/'.$reservation->id.'/recusar', [])
            ->assertSessionHasErrors('justificacao_decisao');

        $this->assertDatabaseHas('reservas', [
            'id' => $reservation->id,
            'estado' => 'PENDENTE',
        ]);
    }

    #[TestDox('Permite abrir o editor de uma reserva pendente')]
    public function test_manager_can_open_the_editor_for_a_pending_reservation(): void
    {
        ['manager' => $manager, 'reservation' => $reservation] = $this->createDecisionContext('PENDENTE');

        $this->actingAs($manager)
            ->get('/gestor/pedidos/'.$reservation->id.'/editar')
            ->assertOk()
            ->assertSee('manager.edit-reservation');
    }

    #[TestDox('Reverte a decisão quando falha o registo na auditoria')]
    public function test_decision_rolls_back_when_audit_persistence_fails(): void
    {
        ['manager' => $manager, 'reservation' => $reservation] = $this->createDecisionContext();
        DB::unprepared("CREATE TRIGGER fail_audit_insert BEFORE INSERT ON registos_auditoria BEGIN SELECT RAISE(ABORT, 'audit failure'); END");

        $this->actingAs($manager)
            ->post('/gestor/pedidos/'.$reservation->id.'/recusar', [
                'justificacao_decisao' => 'Sala indisponível',
            ]);

        $this->assertDatabaseHas('reservas', [
            'id' => $reservation->id,
            'estado' => 'APROVADA',
        ]);
    }

    #[TestDox('Preserva o histórico ao cancelar uma indisponibilidade')]
    public function test_deleting_unavailability_preserves_its_history(): void
    {
        ['manager' => $manager, 'space' => $space] = $this->createDecisionContext();
        $id = DB::table('indisponibilidades')->insertGetId([
            'espaco_id' => $space->id,
            'inicio' => now()->addDay(),
            'fim' => now()->addDays(2),
            'motivo' => 'Manutenção',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($manager)
            ->delete('/gestor/indisponibilidades/'.$id);

        $this->assertDatabaseHas('indisponibilidades', [
            'id' => $id,
            'motivo' => 'Cancelada',
        ]);
    }

    #[TestDox('Preserva o histórico ao marcar um espaço como disponível')]
    public function test_marking_unavailability_available_preserves_its_history(): void
    {
        ['manager' => $manager, 'space' => $space] = $this->createDecisionContext();
        $id = DB::table('indisponibilidades')->insertGetId([
            'espaco_id' => $space->id,
            'inicio' => now()->addDay(),
            'fim' => now()->addDays(2),
            'motivo' => 'Manutenção',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($manager)
            ->put('/gestor/indisponibilidades/'.$id, [
                'espaco_id' => $space->id,
                'inicio' => now()->addDay()->format('Y-m-d H:i:s'),
                'fim' => now()->addDays(2)->format('Y-m-d H:i:s'),
                'estado' => 'DISPONIVEL',
            ]);

        $this->assertDatabaseHas('indisponibilidades', [
            'id' => $id,
            'motivo' => 'Disponível',
        ]);
    }

    /**
     * @return array{manager: User, requester: User, space: Espaco, reservation: Pedido}
     */
    private function createDecisionContext(string $state = 'APROVADA'): array
    {
        $manager = User::create([
            'nome' => 'Gestor Teste',
            'email' => 'gestor@example.test',
            'password' => 'password',
            'perfil' => 'GESTOR_ESPACOS',
            'ativo' => true,
        ]);

        $requester = User::create([
            'nome' => 'Utilizador Teste',
            'email' => 'utilizador@example.test',
            'password' => 'password',
            'perfil' => 'UTILIZADOR',
            'ativo' => true,
        ]);

        $space = Espaco::create([
            'edificio' => 'ISTEC',
            'nome' => 'Sala QA',
            'tipo' => 'SALA',
            'capacidade' => 30,
            'ativo' => true,
        ]);
        $space->gestores()->attach($manager->id);

        $reservation = Pedido::create([
            'utilizador_id' => $requester->id,
            'espaco_id' => $space->id,
            'inicio' => now()->addDays(2),
            'fim' => now()->addDays(2)->addHour(),
            'participantes' => 2,
            'motivo' => 'Teste de reserva',
            'estado' => $state,
        ]);

        return compact('manager', 'requester', 'space', 'reservation');
    }
}
