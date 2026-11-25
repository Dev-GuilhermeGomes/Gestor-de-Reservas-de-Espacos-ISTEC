<?php

namespace App\Http\Controllers;

use App\EstadoReserva;
use App\Http\Requests\ReservaRequest;
use App\Models\Espaco;
use App\Models\Reserva;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
     * Cria um pedido de reserva (fica pendente até o gestor decidir).
     */
    public function store(ReservaRequest $request): RedirectResponse
    {
        auth()->user()->reservas()->create([
            ...$request->dadosReserva(),
            'tipo_utilizacao_id' => $request->integer('tipo_utilizacao_id'),
            'participantes' => $request->integer('participantes'),
            'estado' => EstadoReserva::Pendente,
        ]);

        return redirect()->route('reservas.index')->with('sucesso', 'Pedido de reserva enviado.');
    }

    /**
     * Mostra o formulário para alterar uma reserva.
     */
    public function edit(Reserva $reserva): View
    {
        $this->garantirPermissao('update', $reserva);

        $espacos = Espaco::ativos()->orderBy('nome')->get(['id', 'nome']);

        return view('utilizadores.alterarReserva', compact('reserva', 'espacos'));
    }

    /**
     * Grava as alterações. A reserva volta a ficar pendente porque o gestor tem de aprovar o novo horário/sala.
     */
    public function update(ReservaRequest $request, Reserva $reserva): RedirectResponse
    {
        $this->garantirPermissao('update', $reserva);

        $reserva->update([...$request->dadosReserva(), 'estado' => EstadoReserva::Pendente]);

        return redirect()->route('reservas.index')->with('sucesso', 'Reserva alterada.');
    }

    /**
     * Cancela a reserva (não apaga: muda o estado para CANCELADA).
     */
    public function cancelar(Reserva $reserva): RedirectResponse
    {
        $this->garantirPermissao('delete', $reserva);

        $reserva->update(['estado' => EstadoReserva::Cancelada]);

        return back()->with('sucesso', 'Reserva cancelada.');
    }

    /**
     * Pergunta à ReservaPolicy se o utilizador pode fazer a ação.
     * Se a reserva não for dele: 404. Se já não puder ser mexida: volta à lista com a mensagem de erro.
     *
     * @throws HttpResponseException
     */
    private function garantirPermissao(string $acao, Reserva $reserva): void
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
