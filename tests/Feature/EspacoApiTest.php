<?php

namespace Tests\Feature;

use App\Models\Equipamento;
use App\Models\Espaco;
use App\Models\Indisponibilidade;
use App\Models\Pedido;
use App\Models\TipoUtilizacao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

#[TestDox('API de espaços')]
class EspacoApiTest extends TestCase
{
    use RefreshDatabase;

    #[TestDox('Impede convidados de consultar os espaços')]
    public function test_convidado_nao_acede_aos_espacos(): void
    {
        $this->getJson('/api/v1/espacos')->assertUnauthorized();
    }

    #[TestDox('Lista espaços ativos e permite filtrar por tipo')]
    public function test_utilizador_so_ve_espacos_ativos_e_pode_filtrar_por_tipo(): void
    {
        $utilizador = User::factory()->create();
        Espaco::factory()->create(['nome' => 'Sala 1.01', 'tipo' => 'SALA']);
        Espaco::factory()->create(['nome' => 'Laboratório', 'tipo' => 'LABORATORIO']);
        Espaco::factory()->inativo()->create(['nome' => 'Sala fechada', 'tipo' => 'SALA']);

        $this->actingAs($utilizador)
            ->getJson('/api/v1/espacos?tipo=SALA')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nome', 'Sala 1.01');
    }

    #[TestDox('Mostra apenas equipamentos ativos no detalhe do espaço')]
    public function test_detalhe_do_espaco_mostra_so_equipamentos_ativos(): void
    {
        $utilizador = User::factory()->create();
        $espaco = Espaco::factory()->create();
        Equipamento::factory()->for($espaco)->create(['nome' => 'Projetor']);
        Equipamento::factory()->for($espaco)->create(['nome' => 'Quadro avariado', 'ativo' => false]);

        $this->actingAs($utilizador)
            ->getJson('/api/v1/espacos/'.$espaco->id)
            ->assertOk()
            ->assertJsonCount(1, 'data.equipamentos')
            ->assertJsonPath('data.equipamentos.0.nome', 'Projetor');
    }

    #[TestDox('Não permite consultar um espaço desativado')]
    public function test_utilizador_nao_ve_um_espaco_desativado(): void
    {
        $utilizador = User::factory()->create();
        $espaco = Espaco::factory()->inativo()->create();

        $this->actingAs($utilizador)
            ->getJson('/api/v1/espacos/'.$espaco->id)
            ->assertNotFound();
    }

    #[TestDox('Mostra horários ocupados sem revelar quem fez a reserva')]
    public function test_ocupacao_mostra_horarios_ocupados_sem_revelar_quem_reservou(): void
    {
        $utilizador = User::factory()->create();
        $espaco = Espaco::factory()->create();
        $dia = now()->addDays(3)->setTime(10, 0);
        Pedido::factory()->for($espaco)->create(['inicio' => $dia, 'fim' => $dia->copy()->addHour()]);
        Pedido::factory()->for($espaco)->create([
            'inicio' => $dia->copy()->addHours(2),
            'fim' => $dia->copy()->addHours(3),
            'estado' => 'CANCELADO',
        ]);
        Indisponibilidade::factory()->for($espaco)->create([
            'inicio' => $dia->copy()->setTime(15, 0),
            'fim' => $dia->copy()->setTime(17, 0),
        ]);

        $this->actingAs($utilizador)
            ->getJson('/api/v1/espacos/'.$espaco->id.'/ocupacao?data='.$dia->toDateString())
            ->assertOk()
            ->assertJsonCount(1, 'data.reservas')
            ->assertJsonCount(1, 'data.indisponibilidades')
            ->assertJsonMissingPath('data.reservas.0.utilizador_id')
            ->assertJsonMissingPath('data.reservas.0.motivo');
    }

    #[TestDox('Indica quais os tipos de utilização que precisam de aprovação')]
    public function test_tipos_de_utilizacao_indicam_quais_precisam_de_aprovacao(): void
    {
        $utilizador = User::factory()->create();
        TipoUtilizacao::factory()->reuniao()->create();
        TipoUtilizacao::factory()->evento()->create();

        $this->actingAs($utilizador)
            ->getJson('/api/v1/tipos-utilizacao')
            ->assertOk()
            ->assertJsonPath('data.0.codigo', 'REUNIAO')
            ->assertJsonPath('data.0.precisa_aprovacao', false)
            ->assertJsonPath('data.1.codigo', 'EVENTO')
            ->assertJsonPath('data.1.precisa_aprovacao', true);
    }

    #[TestDox('Permite ao administrador criar um espaço e regista a ação na auditoria')]
    public function test_administrador_cria_um_espaco_e_fica_registado_na_auditoria(): void
    {
        $admin = User::factory()->administrador()->create();

        $resposta = $this->actingAs($admin)
            ->postJson('/api/v1/espacos', [
                'edificio' => 'Edifício C',
                'nome' => 'Sala 3.10',
                'tipo' => 'SALA',
                'capacidade' => 25,
                'piso' => 3,
            ])
            ->assertCreated()
            ->assertJsonPath('data.nome_completo', 'Edifício C - Sala 3.10')
            ->assertJsonPath('data.ativo', true);

        $this->assertDatabaseHas('registos_auditoria', [
            'utilizador_id' => $admin->id,
            'acao' => 'criar',
            'entidade' => 'espaco',
            'entidade_id' => $resposta->json('data.id'),
        ]);
    }

    #[TestDox('Impede o gestor de criar ou alterar espaços pela API')]
    public function test_gestor_nao_pode_criar_nem_alterar_espacos_pela_api(): void
    {
        $gestor = User::factory()->gestor()->create();
        $espaco = Espaco::factory()->create();

        $this->actingAs($gestor)->postJson('/api/v1/espacos', [])->assertForbidden();
        $this->actingAs($gestor)->patchJson('/api/v1/espacos/'.$espaco->id, ['ativo' => false])->assertForbidden();
    }

    #[TestDox('Desativa um espaço sem apagar as reservas existentes')]
    public function test_administrador_desativa_um_espaco_sem_apagar_as_reservas(): void
    {
        $admin = User::factory()->administrador()->create();
        $reserva = Pedido::factory()->create();

        $this->actingAs($admin)
            ->patchJson('/api/v1/espacos/'.$reserva->espaco_id, ['ativo' => false])
            ->assertOk()
            ->assertJsonPath('data.ativo', false);

        $this->assertDatabaseHas('reservas', ['id' => $reserva->id]);
        $this->assertDatabaseHas('registos_auditoria', [
            'acao' => 'desativar',
            'entidade' => 'espaco',
            'entidade_id' => $reserva->espaco_id,
        ]);
    }

    #[TestDox('Permite ao administrador adicionar e alterar equipamento')]
    public function test_administrador_adiciona_e_altera_um_equipamento(): void
    {
        $admin = User::factory()->administrador()->create();
        $espaco = Espaco::factory()->create();

        $equipamentoId = $this->actingAs($admin)
            ->postJson('/api/v1/espacos/'.$espaco->id.'/equipamentos', [
                'nome' => 'Microfone',
                'reservavel' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.espaco_id', $espaco->id)
            ->json('data.id');

        $this->actingAs($admin)
            ->patchJson('/api/v1/equipamentos/'.$equipamentoId, ['ativo' => false])
            ->assertOk()
            ->assertJsonPath('data.ativo', false)
            ->assertJsonPath('data.reservavel', true);
    }
}
