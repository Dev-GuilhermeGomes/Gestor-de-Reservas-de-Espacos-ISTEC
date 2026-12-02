<?php

namespace Tests\Feature\Http\Requests;

use App\EstadoReserva;
use App\Models\Espaco;
use App\Models\Pedido;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\TestCase;

/**
 * O projeto não tem migrations destas tabelas, por isso o teste cria-as em memória só com as colunas necessárias.
 */
#[RequiresPhpExtension('pdo_sqlite')]
class ReservaRequestTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // nunca criar tabelas na base de dados real
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        $this->travelTo('2026-12-01 09:00:00');
        $this->criarTabelas();
    }

    public function test_rejects_new_reservation_when_room_is_unavailable(): void
    {
        $sala = $this->criarSala(capacidade: 20);
        $this->criarIndisponibilidade($sala, '2026-12-02 08:00:00', '2026-12-02 13:00:00');

        $resposta = $this->actingAs($this->criarUtilizador())
            ->post(route('reservar'), $this->pedido($sala, '12:00', '14:00'));

        $resposta->assertSessionHasErrors(['espaco_id' => 'A sala está indisponível nesse horário.']);
        $this->assertDatabaseCount('reservas', 0);
    }

    public function test_creates_reservation_that_starts_when_unavailability_ends(): void
    {
        $sala = $this->criarSala(capacidade: 20);
        $this->criarIndisponibilidade($sala, '2026-12-02 08:00:00', '2026-12-02 13:00:00');

        $resposta = $this->actingAs($this->criarUtilizador())
            ->post(route('reservar'), $this->pedido($sala, '13:00', '14:00'));

        $resposta->assertSessionHasNoErrors()->assertRedirect(route('reservas.index', ['filtro' => 'todos']));
        $this->assertDatabaseHas('reservas', ['espaco_id' => $sala->id, 'estado' => 'PENDENTE', 'participantes' => 10]);
    }

    public function test_rejects_new_reservation_with_more_participants_than_room_capacity(): void
    {
        $sala = $this->criarSala(capacidade: 9);

        $resposta = $this->actingAs($this->criarUtilizador())
            ->post(route('reservar'), $this->pedido($sala, '13:00', '14:00'));

        $resposta->assertSessionHasErrors(['participantes' => 'A sala só tem capacidade para 9 pessoas.']);
        $this->assertDatabaseCount('reservas', 0);
    }

    public function test_rejects_reservation_that_ends_on_another_day(): void
    {
        $sala = $this->criarSala(capacidade: 20);

        $resposta = $this->actingAs($this->criarUtilizador())
            ->post(route('reservar'), [...$this->pedido($sala, '13:00', '14:00'), 'fim' => '2026-12-03T10:00']);

        $resposta->assertSessionHasErrors(['fim' => 'A reserva tem de acabar no mesmo dia em que começa.']);
        $this->assertDatabaseCount('reservas', 0);
    }

    public function test_rejects_changing_reservation_to_room_that_is_too_small(): void
    {
        $utilizador = $this->criarUtilizador();
        $salaAtual = $this->criarSala(capacidade: 20);
        $salaPequena = $this->criarSala(capacidade: 9);
        $reserva = $this->criarReserva($utilizador, $salaAtual);

        $resposta = $this->actingAs($utilizador)
            ->put(route('atualizarReserva', $reserva), $this->pedido($salaPequena, '13:00', '14:00'));

        $resposta->assertSessionHasErrors(['espaco_id' => 'A sala só tem capacidade para 9 pessoas.']);
        $this->assertSame($salaAtual->id, $reserva->fresh()->espaco_id);
    }

    public function test_changes_reservation_to_room_with_exactly_enough_capacity(): void
    {
        $utilizador = $this->criarUtilizador();
        $reserva = $this->criarReserva($utilizador, $this->criarSala(capacidade: 20));
        $salaExata = $this->criarSala(capacidade: 10);

        $resposta = $this->actingAs($utilizador)
            ->put(route('atualizarReserva', $reserva), $this->pedido($salaExata, '13:00', '14:00'));

        $resposta->assertSessionHasNoErrors()->assertRedirect(route('reservas.index', ['filtro' => 'todos']));
        $this->assertSame($salaExata->id, $reserva->fresh()->espaco_id);
    }

    private function criarTabelas(): void
    {
        Schema::create('utilizadores', function (Blueprint $table): void {
            $table->id();
            $table->string('nome');
            $table->string('email');
            $table->string('password');
            $table->string('perfil');
            $table->boolean('ativo');
            $table->timestamps();
        });

        Schema::create('espacos', function (Blueprint $table): void {
            $table->id();
            $table->string('nome');
            $table->integer('capacidade');
            $table->boolean('ativo');
            $table->timestamps();
        });

        Schema::create('tipos_utilizacao', function (Blueprint $table): void {
            $table->id();
            $table->string('nome');
        });

        Schema::create('indisponibilidades', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('espaco_id');
            $table->dateTime('inicio');
            $table->dateTime('fim');
        });

        Schema::create('reservas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('utilizador_id');
            $table->foreignId('espaco_id');
            $table->foreignId('tipo_utilizacao_id');
            $table->dateTime('inicio');
            $table->dateTime('fim');
            $table->text('motivo');
            $table->integer('participantes');
            $table->string('estado');
            $table->timestamps();
        });
    }

    private function criarUtilizador(): User
    {
        return User::create([
            'nome' => 'Utilizador de teste',
            'email' => 'teste@example.com',
            'password' => 'password',
            'perfil' => 'UTILIZADOR',
            'ativo' => true,
        ]);
    }

    private function criarSala(int $capacidade): Espaco
    {
        return Espaco::forceCreate(['nome' => "Sala {$capacidade}", 'capacidade' => $capacidade, 'ativo' => true]);
    }

    private function criarIndisponibilidade(Espaco $sala, string $inicio, string $fim): void
    {
        DB::table('indisponibilidades')->insert(['espaco_id' => $sala->id, 'inicio' => $inicio, 'fim' => $fim]);
    }

    private function criarReserva(User $utilizador, Espaco $sala): Pedido
    {
        return $utilizador->reservas()->create([
            'espaco_id' => $sala->id,
            'tipo_utilizacao_id' => 1,
            'participantes' => 10,
            'motivo' => 'Reunião',
            'inicio' => '2026-12-02 10:00:00',
            'fim' => '2026-12-02 11:00:00',
            'estado' => EstadoReserva::Pendente,
        ]);
    }

    /**
     * @return array<string, int|string>
     */
    private function pedido(Espaco $sala, string $inicio, string $fim): array
    {
        DB::table('tipos_utilizacao')->insertOrIgnore(['id' => 1, 'nome' => 'Reunião']);

        return [
            'inicio' => "2026-12-02T{$inicio}",
            'fim' => "2026-12-02T{$fim}",
            'espaco_id' => $sala->id,
            'tipo_utilizacao_id' => 1,
            'motivo' => 'Reunião',
            'participantes' => 10,
        ];
    }
}
