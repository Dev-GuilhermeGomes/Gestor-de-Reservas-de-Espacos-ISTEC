<?php

namespace App\Http\Controllers;

use App\EstadoReserva;
use App\Http\Requests\ReservaRequest;
use App\Models\Espaco;
use App\Models\Pedido;
use Carbon\Carbon;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class UtilizadorController extends Controller
{
    /**
     * Lista as reservas do utilizador, filtradas por estado (as canceladas nunca aparecem).
     */
    public function index(Request $request): View
    {
        $dados = $request->validate([
            'filtro' => 'sometimes|in:aprovadas,recusadas,todos',
        ]);
        $filtro = $dados['filtro'] ?? 'aprovadas';

        $consulta = auth()->user()->reservas()
            ->where('estado', '!=', EstadoReserva::Cancelada)
            ->with('espaco:id,nome');

        if ($filtro === 'aprovadas') {
            $consulta->where('estado', EstadoReserva::Aprovada);
        } elseif ($filtro === 'recusadas') {
            $consulta->where('estado', EstadoReserva::Recusada);
        }

        // ordenar por inicio aproveita o indice (utilizador_id, inicio) da base de dados
        $reservas = $consulta
            ->latest('inicio')
            ->paginate(15)
            ->withQueryString();

        return view('utilizadores.reservas', compact('reservas', 'filtro'));
    }

    /**
     * Mostra espaços e disponibilidade para pedir uma reserva.
     */
    public function novaReserva(Request $request): View
    {
        $filtros = $request->validate([
            'data' => ['nullable', 'date'],
            'filtro_espaco_id' => ['nullable', 'integer'],
            'tipo' => ['nullable', 'string', 'max:20'],
            'capacidade_minima' => ['nullable', 'integer', 'min:1'],
        ]);

        $espacos = Espaco::ativos()
            ->orderBy('nome')
            ->get(['id', 'nome', 'tipo', 'capacidade']);

        $tiposEspaco = $espacos->pluck('tipo')->filter()->unique()->sort()->values();
        $filtroEspacoId = isset($filtros['filtro_espaco_id']) ? (int) $filtros['filtro_espaco_id'] : null;
        $capacidadeMinima = isset($filtros['capacidade_minima']) ? (int) $filtros['capacidade_minima'] : null;
        $tipoSelecionado = $filtros['tipo'] ?? null;

        $espacosAgenda = $espacos->filter(function (Espaco $espaco) use ($filtroEspacoId, $tipoSelecionado, $capacidadeMinima): bool {
            return ($filtroEspacoId === null || $espaco->id === $filtroEspacoId)
                && ($tipoSelecionado === null || $espaco->tipo === $tipoSelecionado)
                && ($capacidadeMinima === null || $espaco->capacidade >= $capacidadeMinima);
        })->values();

        $data = Carbon::parse($filtros['data'] ?? today()->toDateString())->startOfDay();
        $inicioAgenda = $data->copy()->setTime(8, 0);
        $fimAgenda = $data->copy()->setTime(17, 0);
        $idsEspacosAgenda = $espacosAgenda->modelKeys();
        $horas = range(8, 16);

        $reservas = Pedido::query()
            ->whereIn('espaco_id', $idsEspacosAgenda)
            ->whereIn('estado', EstadoReserva::ativos())
            ->where('inicio', '<', $fimAgenda)
            ->where('fim', '>', $inicioAgenda)
            ->get(['espaco_id', 'tipo_utilizacao_id', 'inicio', 'fim']);

        $indisponibilidades = DB::table('indisponibilidades')
            ->whereIn('espaco_id', $idsEspacosAgenda)
            ->where('inicio', '<', $fimAgenda)
            ->where('fim', '>', $inicioAgenda)
            ->get(['espaco_id', 'inicio', 'fim', 'motivo'])
            ->each(function (object $indisponibilidade): void {
                $indisponibilidade->inicio = Carbon::parse($indisponibilidade->inicio);
                $indisponibilidade->fim = Carbon::parse($indisponibilidade->fim);
            });

        $nomesTipos = DB::table('tipos_utilizacao')->orderBy('prioridade')->pluck('nome', 'id');
        $espacoSelecionado = old('espaco_id', $request->input('espaco_id', $filtroEspacoId ?? $espacos->first()?->id));

        return view('utilizadores.reservar', compact(
            'data',
            'espacos',
            'espacosAgenda',
            'espacoSelecionado',
            'filtros',
            'fimAgenda',
            'horas',
            'indisponibilidades',
            'inicioAgenda',
            'nomesTipos',
            'reservas',
            'tiposEspaco',
        ));
    }

    /**
     * Cria um pedido de reserva (fica pendente até o gestor decidir).
     */
    public function reservar(ReservaRequest $request): RedirectResponse
    {
        auth()->user()->reservas()->create([
            ...$request->dadosReserva(),
            'tipo_utilizacao_id' => $request->integer('tipo_utilizacao_id'),
            'participantes' => $request->integer('participantes'),
            'estado' => EstadoReserva::Pendente,
        ]);

        // em "Todos", porque o pedido fica pendente e nao apareceria em "Aprovados"
        return redirect()->route('reservas.index', ['filtro' => 'todos'])->with('sucesso', 'Pedido de reserva enviado.');
    }

    /**
     * Mostra o formulário para alterar uma reserva.
     */
    public function alterarReserva(Pedido $reserva): View
    {
        $this->garantirPermissao('update', $reserva);

        $espacos = Espaco::ativos()->orderBy('nome')->get(['id', 'nome']);

        return view('utilizadores.alterarReserva', compact('reserva', 'espacos'));
    }

    /**
     * Grava as alterações. A reserva volta a ficar pendente porque o gestor tem de aprovar o novo horário/sala.
     */
    public function atualizarReserva(ReservaRequest $request, Pedido $reserva): RedirectResponse
    {
        $this->garantirPermissao('update', $reserva);

        $reserva->update([...$request->dadosReserva(), 'estado' => EstadoReserva::Pendente]);

        return redirect()->route('reservas.index', ['filtro' => 'todos'])->with('sucesso', 'Reserva alterada.');
    }

    /**
     * Cancela a reserva (não apaga: muda o estado para CANCELADA).
     */
    public function cancelarReserva(Pedido $reserva): RedirectResponse
    {
        $this->garantirPermissao('delete', $reserva);

        $reserva->update(['estado' => EstadoReserva::Cancelada]);

        return back()->with('sucesso', 'Reserva cancelada.');
    }

    /**
     * Pergunta à PedidoPolicy se o utilizador pode fazer a ação.
     * Se a reserva não for dele: 404. Se já não puder ser mexida: volta à lista com a mensagem de erro.
     *
     * @throws HttpResponseException
     */
    private function garantirPermissao(string $acao, Pedido $reserva): void
    {
        $resposta = Gate::inspect($acao, $reserva);

        if ($resposta->allowed()) {
            return;
        }

        if ($resposta->status() === 404) {
            abort(404);
        }

        throw new HttpResponseException(
            redirect()->route('reservas.index')->with('erro', $resposta->message())
        );
    }
}
