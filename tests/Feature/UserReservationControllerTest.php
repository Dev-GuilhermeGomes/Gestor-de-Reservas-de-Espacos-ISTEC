<?php

namespace Tests\Feature;

use App\Models\Espaco;
use App\Models\Pedido;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

#[TestDox('Reservas de utilizadores')]
class UserReservationControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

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
            $table->unsignedInteger('piso')->nullable();
            $table->text('descricao')->nullable();
            $table->unsignedInteger('antecedencia_min_dias')->default(0);
            $table->unsignedInteger('antecedencia_max_dias')->default(365);
            $table->unsignedInteger('duracao_max_minutos')->default(480);
            $table->boolean('aprovacao_automatica')->default(false);
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });

        Schema::create('tipos_utilizacao', function (Blueprint $table): void {
            $table->id();
            $table->string('codigo')->unique();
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
            $table->text('motivo');
            $table->unsignedInteger('participantes')->default(1);
            $table->text('necessidades_tecnicas')->nullable();
            $table->string('estado');
            $table->unsignedBigInteger('decidido_por')->nullable();
            $table->timestamp('decidido_em')->nullable();
            $table->text('justificacao_decisao')->nullable();
            $table->timestamp('proposta_inicio')->nullable();
            $table->timestamp('proposta_fim')->nullable();
            $table->unsignedBigInteger('proposta_espaco_id')->nullable();
            $table->timestamps();
        });

        Schema::create('indisponibilidades', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('espaco_id');
            $table->timestamp('inicio');
            $table->timestamp('fim');
            $table->string('motivo');
            $table->unsignedBigInteger('criado_por')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    #[TestDox('Aprova automaticamente reservas que não são eventos')]
    public function test_non_event_reservations_are_approved_automatically(): void
    {
        $user = $this->makeUser(1, 'user@example.test');
        $space = $this->createSpace();
        $typeId = $this->createUtilizationType();
        $start = now()->addDays(2)->setTime(10, 0);

        $this->actingAs($user)
            ->post('/utilizador/reservar', [
                'espaco_id' => $space->id,
                'tipo_utilizacao_id' => $typeId,
                'inicio' => $start->format('Y-m-d H:i:s'),
                'fim' => $start->copy()->addHour()->format('Y-m-d H:i:s'),
                'participantes' => 3,
                'motivo' => 'Reunião de projeto',
            ])
            ->assertRedirect('/utilizador/reservas')
            ->assertSessionHas('sucesso', 'Reserva aprovada automaticamente.');

        $this->assertDatabaseHas('reservas', [
            'utilizador_id' => $user->id,
            'espaco_id' => $space->id,
            'tipo_utilizacao_id' => $typeId,
            'estado' => 'APROVADA',
            'motivo' => 'Reunião de projeto',
        ]);
    }

    #[TestDox('Define o dia seguinte como data inicial na página de reservas')]
    public function test_booking_page_defaults_to_tomorrow_so_early_slots_are_available(): void
    {
        $user = $this->makeUser(1, 'user@example.test');
        $tomorrow = now()->addDay()->toDateString();

        $this->actingAs($user)
            ->get('/utilizador/reservar')
            ->assertOk()
            ->assertSee($tomorrow);
    }

    #[TestDox('Rejeita reservas com mais participantes do que a capacidade do espaço')]
    public function test_user_cannot_reserve_more_participants_than_the_space_capacity(): void
    {
        $user = $this->makeUser(1, 'user@example.test');
        $space = $this->createSpace(capacity: 2);
        $typeId = $this->createUtilizationType();
        $start = now()->addDays(2)->setTime(10, 0);

        $this->actingAs($user)
            ->post('/utilizador/reservar', [
                'espaco_id' => $space->id,
                'tipo_utilizacao_id' => $typeId,
                'inicio' => $start->format('Y-m-d H:i:s'),
                'fim' => $start->copy()->addHour()->format('Y-m-d H:i:s'),
                'participantes' => 3,
                'motivo' => 'Reunião de projeto',
            ])
            ->assertSessionHasErrors('participantes');

        $this->assertDatabaseCount('reservas', 0);
    }

    #[TestDox('Impede reservas que se sobreponham a uma reserva aprovada')]
    public function test_user_cannot_submit_a_reservation_during_an_approved_booking(): void
    {
        $user = $this->makeUser(1, 'user@example.test');
        $space = $this->createSpace();
        $typeId = $this->createUtilizationType();
        $start = now()->addDays(2)->setTime(10, 0);
        $this->createReservation($user, $space, $start);

        $this->actingAs($this->makeUser(2, 'second@example.test'))
            ->post('/utilizador/reservar', [
                'espaco_id' => $space->id,
                'tipo_utilizacao_id' => $typeId,
                'inicio' => $start->copy()->addMinutes(30)->format('Y-m-d H:i:s'),
                'fim' => $start->copy()->addHours(2)->format('Y-m-d H:i:s'),
                'participantes' => 3,
                'motivo' => 'Reunião de projeto',
            ])
            ->assertSessionHasErrors('inicio');

        $this->assertDatabaseCount('reservas', 1);
    }

    #[TestDox('Impede reservas durante uma indisponibilidade do espaço')]
    public function test_user_cannot_submit_a_reservation_during_an_unavailability(): void
    {
        $user = $this->makeUser(1, 'user@example.test');
        $space = $this->createSpace();
        $typeId = $this->createUtilizationType();
        $start = now()->addDays(2)->setTime(10, 0);

        Schema::getConnection()->table('indisponibilidades')->insert([
            'espaco_id' => $space->id,
            'inicio' => $start,
            'fim' => $start->copy()->addHour(),
            'motivo' => 'Manutenção',
        ]);

        $this->actingAs($user)
            ->post('/utilizador/reservar', [
                'espaco_id' => $space->id,
                'tipo_utilizacao_id' => $typeId,
                'inicio' => $start->format('Y-m-d H:i:s'),
                'fim' => $start->copy()->addHour()->format('Y-m-d H:i:s'),
                'participantes' => 3,
                'motivo' => 'Reunião de projeto',
            ])
            ->assertSessionHasErrors('inicio');

        $this->assertDatabaseCount('reservas', 0);
    }

    #[TestDox('Impede reservas que se sobreponham a um pedido pendente de evento')]
    public function test_user_cannot_submit_a_reservation_during_a_pending_event_request(): void
    {
        $user = $this->makeUser(1, 'user@example.test');
        $space = $this->createSpace();
        $eventTypeId = $this->createUtilizationType('EVENTO', 'Evento institucional');
        $typeId = $this->createUtilizationType();
        $start = now()->addDays(2)->setTime(10, 0);
        $this->createReservation($user, $space, $start, 'PENDENTE', 'Evento a aguardar aprovação', $eventTypeId);

        $this->actingAs($this->makeUser(2, 'second@example.test'))
            ->post('/utilizador/reservar', [
                'espaco_id' => $space->id,
                'tipo_utilizacao_id' => $typeId,
                'inicio' => $start->format('Y-m-d H:i:s'),
                'fim' => $start->copy()->addHour()->format('Y-m-d H:i:s'),
                'participantes' => 3,
                'motivo' => 'Aula de projeto',
            ])
            ->assertSessionHasErrors('inicio');

        $this->assertDatabaseCount('reservas', 1);
    }

    #[TestDox('Não revela no histórico as reservas de outros utilizadores')]
    public function test_reservation_history_does_not_expose_another_users_records(): void
    {
        $user = $this->makeUser(1, 'user@example.test');
        $otherUser = $this->makeUser(2, 'second@example.test');
        $space = $this->createSpace();
        $start = now()->addDays(2)->setTime(10, 0);
        $this->createReservation($user, $space, $start, 'APROVADA', 'Reserva minha');
        $this->createReservation($otherUser, $space, $start->copy()->addHours(2), 'APROVADA', 'Informação privada');

        $this->actingAs($user)
            ->get('/utilizador/reservas?estado=TODAS')
            ->assertOk()
            ->assertSee('user.reservations')
            ->assertSee('Reserva minha')
            ->assertDontSee('Informação privada');
    }

    #[TestDox('Permite alterar uma reserva futura não-evento e aprova-a automaticamente')]
    public function test_user_can_update_their_future_non_event_reservation_and_it_is_approved_automatically(): void
    {
        $user = $this->makeUser(1, 'user@example.test');
        $space = $this->createSpace();
        $typeId = $this->createUtilizationType();
        $reservation = $this->createReservation($user, $space, now()->addDays(2)->setTime(10, 0));
        $newStart = now()->addDays(3)->setTime(11, 0);

        $this->actingAs($user)
            ->put('/utilizador/reservas/'.$reservation->id, [
                'espaco_id' => $space->id,
                'tipo_utilizacao_id' => $typeId,
                'inicio' => $newStart->format('Y-m-d H:i:s'),
                'fim' => $newStart->copy()->addHour()->format('Y-m-d H:i:s'),
                'participantes' => 2,
                'motivo' => 'Novo horário',
            ])
            ->assertRedirect('/utilizador/reservas');

        $this->assertDatabaseHas('reservas', [
            'id' => $reservation->id,
            'tipo_utilizacao_id' => $typeId,
            'estado' => 'APROVADA',
            'motivo' => 'Novo horário',
        ]);
    }

    #[TestDox('Impede cancelar a reserva de outro utilizador')]
    public function test_user_cannot_cancel_another_users_reservation(): void
    {
        $owner = $this->makeUser(1, 'owner@example.test');
        $otherUser = $this->makeUser(2, 'second@example.test');
        $space = $this->createSpace();
        $reservation = $this->createReservation($owner, $space, now()->addDays(2)->setTime(10, 0));

        $this->actingAs($otherUser)
            ->post('/utilizador/reservas/'.$reservation->id.'/cancelar')
            ->assertNotFound();

        $this->assertDatabaseHas('reservas', [
            'id' => $reservation->id,
            'estado' => 'APROVADA',
        ]);
    }

    #[TestDox('Impede cancelar uma reserva passada')]
    public function test_user_cannot_cancel_a_past_reservation(): void
    {
        $user = $this->makeUser(1, 'user@example.test');
        $space = $this->createSpace();
        $reservation = $this->createReservation($user, $space, now()->subHours(2));

        $this->actingAs($user)
            ->post('/utilizador/reservas/'.$reservation->id.'/cancelar')
            ->assertNotFound();

        $this->assertDatabaseHas('reservas', [
            'id' => $reservation->id,
            'estado' => 'APROVADA',
        ]);
    }

    #[TestDox('Permite cancelar uma reserva futura própria')]
    public function test_user_can_cancel_their_future_reservation(): void
    {
        $user = $this->makeUser(1, 'user@example.test');
        $space = $this->createSpace();
        $reservation = $this->createReservation($user, $space, now()->addDays(2)->setTime(10, 0));

        $this->actingAs($user)
            ->post('/utilizador/reservas/'.$reservation->id.'/cancelar')
            ->assertRedirect('/utilizador/reservas');

        $this->assertDatabaseHas('reservas', [
            'id' => $reservation->id,
            'estado' => 'CANCELADO',
        ]);
    }

    #[TestDox('Impede alterar uma reserva passada')]
    public function test_user_cannot_update_a_past_reservation(): void
    {
        $user = $this->makeUser(1, 'user@example.test');
        $space = $this->createSpace();
        $typeId = $this->createUtilizationType();
        $reservation = $this->createReservation($user, $space, now()->subHours(2));
        $newStart = now()->addDays(2)->setTime(10, 0);

        $this->actingAs($user)
            ->put('/utilizador/reservas/'.$reservation->id, [
                'espaco_id' => $space->id,
                'tipo_utilizacao_id' => $typeId,
                'inicio' => $newStart->format('Y-m-d H:i:s'),
                'fim' => $newStart->copy()->addHour()->format('Y-m-d H:i:s'),
                'participantes' => 2,
                'motivo' => 'Tentativa de alteração',
            ])
            ->assertNotFound();

        $this->assertDatabaseHas('reservas', [
            'id' => $reservation->id,
            'estado' => 'APROVADA',
            'motivo' => 'Reserva de teste',
        ]);
    }

    #[TestDox('Permite pedir um evento para um intervalo personalizado de datas')]
    public function test_user_can_submit_an_event_reservation_for_a_custom_date_range(): void
    {
        $this->travelTo(Carbon::parse('2026-12-12 14:00:00'));
        $user = $this->makeUser(1, 'user@example.test');
        $space = $this->createSpace();
        Schema::getConnection()
            ->table('espacos')
            ->where('id', $space->id)
            ->update(['aprovacao_automatica' => true]);
        $eventTypeId = $this->createUtilizationType('EVENTO', 'Evento institucional');
        $start = now()->addWeek();
        $end = now()->addWeeks(2)->setTime(18, 0);

        $this->actingAs($user)
            ->post('/utilizador/reservar', [
                'espaco_id' => $space->id,
                'tipo_utilizacao_id' => $eventTypeId,
                'inicio' => $start->format('Y-m-d H:i:s'),
                'fim' => $end->format('Y-m-d H:i:s'),
                'participantes' => 10,
                'motivo' => 'Evento institucional de uma semana',
            ])
            ->assertRedirect('/utilizador/reservas?estado=PENDENTES')
            ->assertSessionHas('sucesso', 'Pedido de evento enviado para aprovação.');

        $this->assertDatabaseHas('reservas', [
            'utilizador_id' => $user->id,
            'espaco_id' => $space->id,
            'tipo_utilizacao_id' => $eventTypeId,
            'estado' => 'PENDENTE',
            'inicio' => $start->format('Y-m-d H:i:s'),
            'fim' => $end->format('Y-m-d H:i:s'),
        ]);

        $this->actingAs($user)
            ->get('/utilizador/reservas?estado=PENDENTES')
            ->assertOk()
            ->assertSee('Evento institucional de uma semana');
    }

    #[TestDox('Rejeita eventos pedidos com menos de sete dias de antecedência')]
    public function test_user_cannot_submit_an_event_with_less_than_seven_days_notice(): void
    {
        $this->travelTo(Carbon::parse('2026-12-12 14:00:00'));
        $user = $this->makeUser(1, 'user@example.test');
        $space = $this->createSpace();
        $eventTypeId = $this->createUtilizationType('EVENTO', 'Evento institucional');
        $start = now()->addDay();

        $this->actingAs($user)
            ->post('/utilizador/reservar', [
                'espaco_id' => $space->id,
                'tipo_utilizacao_id' => $eventTypeId,
                'inicio' => $start->format('Y-m-d H:i:s'),
                'fim' => $start->copy()->addDays(2)->format('Y-m-d H:i:s'),
                'participantes' => 10,
                'motivo' => 'Evento institucional',
            ])
            ->assertSessionHasErrors([
                'inicio' => 'Os eventos têm de ser pedidos com pelo menos 7 dias de antecedência.',
            ]);

        $this->assertDatabaseCount('reservas', 0);
    }

    #[TestDox('Impede eventos que se sobreponham a outra reserva durante o intervalo')]
    public function test_event_reservation_cannot_overlap_a_booking_in_the_middle_of_its_date_range(): void
    {
        $user = $this->makeUser(1, 'user@example.test');
        $space = $this->createSpace();
        $eventTypeId = $this->createUtilizationType('EVENTO', 'Evento institucional');
        $start = now()->addDays(9)->setTime(9, 0);
        $this->createReservation($this->makeUser(2, 'second@example.test'), $space, $start->copy()->addDays(3));

        $this->actingAs($user)
            ->post('/utilizador/reservar', [
                'espaco_id' => $space->id,
                'tipo_utilizacao_id' => $eventTypeId,
                'inicio' => $start->format('Y-m-d H:i:s'),
                'fim' => $start->copy()->addDays(7)->setTime(18, 0)->format('Y-m-d H:i:s'),
                'participantes' => 3,
                'motivo' => 'Evento institucional de uma semana',
            ])
            ->assertSessionHasErrors('inicio');

        $this->assertDatabaseCount('reservas', 1);
    }

    #[TestDox('Impede reservas não-evento que abranjam vários dias')]
    public function test_non_event_reservation_cannot_span_multiple_dates(): void
    {
        $user = $this->makeUser(1, 'user@example.test');
        $space = $this->createSpace();
        $typeId = $this->createUtilizationType();
        $start = now()->addDays(2)->setTime(9, 0);

        $this->actingAs($user)
            ->post('/utilizador/reservar', [
                'espaco_id' => $space->id,
                'tipo_utilizacao_id' => $typeId,
                'inicio' => $start->format('Y-m-d H:i:s'),
                'fim' => $start->copy()->addDays(1)->setTime(18, 0)->format('Y-m-d H:i:s'),
                'participantes' => 2,
                'motivo' => 'Reunião de projeto',
            ])
            ->assertSessionHasErrors([
                'fim' => 'Seleciona “Evento institucional” para reservar entre várias datas.',
            ]);

        $this->assertDatabaseCount('reservas', 0);
    }

    #[TestDox('Permite alterar o intervalo de datas de um evento')]
    public function test_user_can_update_an_event_reservation_and_keep_its_date_range(): void
    {
        $user = $this->makeUser(1, 'user@example.test');
        $space = $this->createSpace();
        $eventTypeId = $this->createUtilizationType('EVENTO', 'Evento institucional');
        $reservation = $this->createReservation(
            $user,
            $space,
            now()->addDays(9)->setTime(9, 0),
            'PENDENTE',
            'Evento antes da alteração',
            $eventTypeId,
        );
        $newStart = now()->addDays(11)->setTime(10, 0);
        $newEnd = now()->addDays(18)->setTime(18, 0);

        $this->actingAs($user)
            ->put('/utilizador/reservas/'.$reservation->id, [
                'espaco_id' => $space->id,
                'tipo_utilizacao_id' => $eventTypeId,
                'inicio' => $newStart->format('Y-m-d H:i:s'),
                'fim' => $newEnd->format('Y-m-d H:i:s'),
                'participantes' => 10,
                'motivo' => 'Evento atualizado',
            ])
            ->assertRedirect('/utilizador/reservas?estado=PENDENTES');

        $this->assertDatabaseHas('reservas', [
            'id' => $reservation->id,
            'tipo_utilizacao_id' => $eventTypeId,
            'inicio' => $newStart->format('Y-m-d H:i:s'),
            'fim' => $newEnd->format('Y-m-d H:i:s'),
            'motivo' => 'Evento atualizado',
        ]);
    }

    #[TestDox('Permite alterar os detalhes de um evento sem reaplicar o prazo de antecedência')]
    public function test_user_can_edit_an_event_details_without_reapplying_the_notice_period(): void
    {
        $user = $this->makeUser(1, 'user@example.test');
        $space = $this->createSpace();
        $eventTypeId = $this->createUtilizationType('EVENTO', 'Evento institucional');
        $start = now()->addDays(2)->setTime(9, 0);
        $reservation = $this->createReservation(
            $user,
            $space,
            $start,
            'PENDENTE',
            'Evento antes da alteração',
            $eventTypeId,
        );

        $this->actingAs($user)
            ->put('/utilizador/reservas/'.$reservation->id, [
                'espaco_id' => $space->id,
                'tipo_utilizacao_id' => $eventTypeId,
                'inicio' => $start->format('Y-m-d H:i:s'),
                'fim' => $start->copy()->addHour()->format('Y-m-d H:i:s'),
                'participantes' => 3,
                'motivo' => 'Detalhes atualizados',
            ])
            ->assertRedirect('/utilizador/reservas?estado=PENDENTES');

        $this->assertDatabaseHas('reservas', [
            'id' => $reservation->id,
            'inicio' => $start->format('Y-m-d H:i:s'),
            'motivo' => 'Detalhes atualizados',
        ]);
    }

    private function createUtilizationType(string $code = 'REUNIAO', string $name = 'Reunião'): int
    {
        return (int) Schema::getConnection()->table('tipos_utilizacao')->insertGetId([
            'codigo' => $code,
            'nome' => $name,
            'prioridade' => 1,
        ]);
    }

    private function makeUser(int $id, string $email): User
    {
        return (new User)->forceFill([
            'id' => $id,
            'nome' => 'Utilizador de teste',
            'email' => $email,
            'perfil' => 'UTILIZADOR',
            'ativo' => true,
        ]);
    }

    private function createSpace(int $capacity = 12): Espaco
    {
        return Espaco::query()->create([
            'edificio' => 'ISTEC',
            'nome' => 'Sala de teste',
            'tipo' => 'SALA',
            'capacidade' => $capacity,
            'ativo' => true,
        ]);
    }

    private function createReservation(
        User $user,
        Espaco $space,
        Carbon $start,
        string $state = 'APROVADA',
        string $reason = 'Reserva de teste',
        ?int $utilizationTypeId = null,
    ): Pedido {
        return Pedido::query()->create([
            'utilizador_id' => $user->id,
            'espaco_id' => $space->id,
            'tipo_utilizacao_id' => $utilizationTypeId,
            'inicio' => $start,
            'fim' => $start->copy()->addHour(),
            'participantes' => 2,
            'motivo' => $reason,
            'estado' => $state,
        ]);
    }
}
