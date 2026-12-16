<?php

namespace App\Http\Controllers;

use App\Models\Espaco;
use App\Models\Pedido;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserReservationController extends Controller
{
    public function history(Request $request): View
    {
        $estado = $request->query('estado', 'APROVADAS');
        $estadosPermitidos = ['APROVADAS', 'PENDENTES', 'RECUSADAS', 'TODAS'];

        if (! in_array($estado, $estadosPermitidos, true)) {
            $estado = 'APROVADAS';
        }

        $nomesTipos = DB::table('tipos_utilizacao')->pluck('nome', 'id');
        $pedidos = Pedido::query()
            ->where('utilizador_id', Auth::id())
            ->when($estado === 'APROVADAS', function ($query): void {
                $query->where('estado', 'APROVADA');
            })
            ->when($estado === 'PENDENTES', function ($query): void {
                $query->where('estado', 'PENDENTE');
            })
            ->when($estado === 'RECUSADAS', function ($query): void {
                $query->where('estado', 'RECUSADA');
            })
            ->with('espaco:id,edificio,nome')
            ->orderByDesc('inicio')
            ->get([
                'id',
                'utilizador_id',
                'espaco_id',
                'tipo_utilizacao_id',
                'inicio',
                'fim',
                'participantes',
                'motivo',
                'estado',
                'justificacao_decisao',
            ])
            ->map(function (Pedido $pedido) use ($nomesTipos): array {
                return [
                    'id' => $pedido->id,
                    'espaco' => $pedido->espaco,
                    'tipo_utilizacao' => $pedido->tipo_utilizacao_id === null
                        ? null
                        : ($nomesTipos[$pedido->tipo_utilizacao_id] ?? null),
                    'inicio' => $pedido->inicio,
                    'fim' => $pedido->fim,
                    'participantes' => $pedido->participantes,
                    'motivo' => $pedido->motivo,
                    'estado' => $pedido->estado,
                    'justificacao_decisao' => $pedido->justificacao_decisao,
                    'editavel' => $this->podeAlterar($pedido),
                ];
            });

        return $this->reactPage('user.reservations', [
            'reservas' => $pedidos,
            'estadoAtual' => $estado,
        ]);
    }

    public function create(Request $request): View
    {
        $filtros = $request->validate([
            'data' => ['nullable', 'date_format:Y-m-d'],
            'tipo' => ['nullable', 'string', 'max:50'],
            'espaco' => ['nullable', 'integer'],
        ]);
        $dataAnterior = old('inicio');
        $data = $filtros['data']
            ?? ($dataAnterior !== null ? CarbonImmutable::parse($dataAnterior)->toDateString() : now()->addDay()->toDateString());
        $inicioDia = CarbonImmutable::parse($data)->startOfDay();
        $fimDia = $inicioDia->endOfDay();

        $espacosBase = Espaco::query()
            ->where('ativo', true)
            ->orderBy('edificio')
            ->orderBy('nome');
        $todosEspacos = (clone $espacosBase)->get(['id', 'edificio', 'nome', 'tipo', 'capacidade']);
        $espacosVisiveis = (clone $espacosBase)
            ->when(isset($filtros['tipo']) && $filtros['tipo'] !== '', function ($query) use ($filtros): void {
                $query->where('tipo', $filtros['tipo']);
            })
            ->when(isset($filtros['espaco']), function ($query) use ($filtros): void {
                $query->whereKey($filtros['espaco']);
            })
            ->get(['id', 'edificio', 'nome', 'tipo', 'capacidade']);

        $espacoIds = $espacosVisiveis->modelKeys();
        $reservas = Pedido::query()
            ->whereIn('espaco_id', $espacoIds)
            ->whereIn('estado', ['PENDENTE', 'APROVADA'])
            ->where('inicio', '<', $fimDia)
            ->where('fim', '>', $inicioDia)
            ->get(['id', 'espaco_id', 'inicio', 'fim', 'estado']);

        $indisponibilidades = DB::table('indisponibilidades')
            ->whereIn('espaco_id', $espacoIds)
            ->whereNotIn('motivo', ['Disponível', 'Cancelada'])
            ->where('inicio', '<', $fimDia)
            ->where('fim', '>', $inicioDia)
            ->get(['espaco_id', 'inicio', 'fim', 'motivo']);

        return $this->reactPage('user.reservation', [
            'espacos' => $todosEspacos,
            'espacosVisiveis' => $espacosVisiveis,
            'tiposUtilizacao' => DB::table('tipos_utilizacao')
                ->orderBy('prioridade')
                ->get(['id', 'codigo', 'nome']),
            'reservas' => $reservas,
            'indisponibilidades' => $indisponibilidades,
            'data' => $data,
            'dataMinima' => now()->toDateString(),
            'dataHoraMinimaEvento' => now()->addWeek()->toIso8601String(),
            'tipoAtual' => $filtros['tipo'] ?? '',
            'espacoAtual' => $filtros['espaco'] ?? '',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $dados = $this->validarReserva($request);
        $estadoInicial = $this->estadoInicial($dados['tipo_utilizacao_codigo']);

        DB::transaction(function () use ($dados, $estadoInicial): void {
            $espaco = Espaco::query()
                ->where('ativo', true)
                ->lockForUpdate()
                ->findOrFail($dados['espaco_id']);

            $this->validarCapacidade($espaco, $dados['participantes']);
            $inicio = CarbonImmutable::parse($dados['inicio']);
            $fim = CarbonImmutable::parse($dados['fim']);
            $this->validarDisponibilidade($espaco, $inicio, $fim);

            Pedido::query()->create([
                'utilizador_id' => Auth::id(),
                'espaco_id' => $espaco->id,
                'tipo_utilizacao_id' => $dados['tipo_utilizacao_id'],
                'inicio' => $inicio,
                'fim' => $fim,
                'participantes' => $dados['participantes'],
                'motivo' => $dados['motivo'],
                'estado' => $estadoInicial,
            ]);
        });

        $destino = $estadoInicial === 'PENDENTE'
            ? '/utilizador/reservas?estado=PENDENTES'
            : '/utilizador/reservas';

        return redirect($destino)->with(
            'sucesso',
            $estadoInicial === 'APROVADA'
                ? 'Reserva aprovada automaticamente.'
                : 'Pedido de evento enviado para aprovação.',
        );
    }

    public function edit(Pedido $pedido): View
    {
        $this->garantirProprietario($pedido);
        abort_unless($this->podeAlterar($pedido), 404);

        return $this->reactPage('user.edit-reservation', [
            'reserva' => $pedido->load('espaco'),
            'espacos' => Espaco::query()
                ->where('ativo', true)
                ->orderBy('edificio')
                ->orderBy('nome')
                ->get(['id', 'edificio', 'nome', 'capacidade']),
            'tiposUtilizacao' => DB::table('tipos_utilizacao')
                ->orderBy('prioridade')
                ->get(['id', 'codigo', 'nome']),
        ]);
    }

    public function update(Request $request, Pedido $pedido): RedirectResponse
    {
        $dados = $this->validarReserva($request, $pedido);
        $estadoInicial = $this->estadoInicial($dados['tipo_utilizacao_codigo']);

        DB::transaction(function () use ($dados, $pedido, $estadoInicial): void {
            $reserva = Pedido::query()->lockForUpdate()->findOrFail($pedido->id);
            $this->garantirProprietario($reserva);
            abort_unless($this->podeAlterar($reserva), 404);

            $espaco = Espaco::query()
                ->where('ativo', true)
                ->lockForUpdate()
                ->findOrFail($dados['espaco_id']);
            $this->validarCapacidade($espaco, $dados['participantes']);
            $inicio = CarbonImmutable::parse($dados['inicio']);
            $fim = CarbonImmutable::parse($dados['fim']);
            $this->validarDisponibilidade($espaco, $inicio, $fim, $reserva->id);

            $reserva->update([
                'espaco_id' => $espaco->id,
                'tipo_utilizacao_id' => $dados['tipo_utilizacao_id'],
                'inicio' => $inicio,
                'fim' => $fim,
                'participantes' => $dados['participantes'],
                'motivo' => $dados['motivo'],
                'estado' => $estadoInicial,
                'decidido_por' => null,
                'decidido_em' => null,
                'justificacao_decisao' => null,
            ]);
        });

        $destino = $estadoInicial === 'PENDENTE'
            ? '/utilizador/reservas?estado=PENDENTES'
            : '/utilizador/reservas';

        return redirect($destino)->with('sucesso', 'Reserva atualizada.');
    }

    public function cancel(Pedido $pedido): RedirectResponse
    {
        $this->garantirProprietario($pedido);
        abort_unless($this->podeAlterar($pedido), 404);

        $pedido->update(['estado' => 'CANCELADO']);

        return redirect('/utilizador/reservas')->with('sucesso', 'Reserva cancelada.');
    }

    /**
     * @return array{espaco_id: int, tipo_utilizacao_id: int, tipo_utilizacao_codigo: string, inicio: string, fim: string, participantes: int, motivo: string}
     */
    private function validarReserva(Request $request, ?Pedido $reserva = null): array
    {
        $dados = $request->validate([
            'espaco_id' => ['required', 'integer', 'exists:espacos,id'],
            'tipo_utilizacao_id' => ['required', 'integer', 'exists:tipos_utilizacao,id'],
            'inicio' => ['required', 'date', 'after:now'],
            'fim' => ['required', 'date', 'after:inicio'],
            'participantes' => ['required', 'integer', 'min:1'],
            'motivo' => ['required', 'string', 'min:3', 'max:2000'],
        ]);
        $tipo = DB::table('tipos_utilizacao')
            ->where('id', $dados['tipo_utilizacao_id'])
            ->value('codigo');

        if ($tipo === null) {
            throw ValidationException::withMessages([
                'tipo_utilizacao_id' => 'Seleciona um tipo de utilização válido.',
            ]);
        }

        $dados['tipo_utilizacao_codigo'] = $tipo;
        $inicio = CarbonImmutable::parse($dados['inicio']);
        $fim = CarbonImmutable::parse($dados['fim']);

        $inicioFoiAlterado = $reserva === null
            || (int) $reserva->tipo_utilizacao_id !== (int) $dados['tipo_utilizacao_id']
            || ! $reserva->inicio->equalTo($inicio);

        if ($tipo === 'EVENTO' && $inicioFoiAlterado && $inicio->lt(now()->addWeek())) {
            throw ValidationException::withMessages([
                'inicio' => 'Os eventos têm de ser pedidos com pelo menos 7 dias de antecedência.',
            ]);
        }

        if ($tipo !== 'EVENTO' && $inicio->toDateString() !== $fim->toDateString()) {
            throw ValidationException::withMessages([
                'fim' => 'Seleciona “Evento institucional” para reservar entre várias datas.',
            ]);
        }

        return $dados;
    }

    private function validarCapacidade(Espaco $espaco, int $participantes): void
    {
        if ($participantes > $espaco->capacidade) {
            throw ValidationException::withMessages([
                'participantes' => 'O número de participantes excede a capacidade do espaço.',
            ]);
        }
    }

    private function validarDisponibilidade(
        Espaco $espaco,
        CarbonImmutable $inicio,
        CarbonImmutable $fim,
        ?int $reservaIgnorada = null,
    ): void {
        $reservaConflitante = Pedido::query()
            ->where('espaco_id', $espaco->id)
            ->whereIn('estado', ['PENDENTE', 'APROVADA'])
            ->where('inicio', '<', $fim)
            ->where('fim', '>', $inicio)
            ->when($reservaIgnorada !== null, function ($query) use ($reservaIgnorada): void {
                $query->where('id', '!=', $reservaIgnorada);
            })
            ->exists();

        $indisponivel = DB::table('indisponibilidades')
            ->where('espaco_id', $espaco->id)
            ->whereNotIn('motivo', ['Disponível', 'Cancelada'])
            ->where('inicio', '<', $fim)
            ->where('fim', '>', $inicio)
            ->exists();

        if ($reservaConflitante || $indisponivel) {
            throw ValidationException::withMessages([
                'inicio' => 'O espaço não está disponível nesse horário. Escolhe outro período.',
            ]);
        }
    }

    private function estadoInicial(string $tipoUtilizacao): string
    {
        return $tipoUtilizacao === 'EVENTO' ? 'PENDENTE' : 'APROVADA';
    }

    private function garantirProprietario(Pedido $pedido): void
    {
        abort_unless((int) $pedido->utilizador_id === (int) Auth::id(), 404);
    }

    private function podeAlterar(Pedido $pedido): bool
    {
        return in_array($pedido->estado, ['APROVADA', 'PENDENTE'], true)
            && $pedido->inicio->isFuture();
    }
}
