<?php

namespace App\Http\Controllers;

use App\Models\Espaco;
use App\Models\Pedido;
use App\Notifications\ReservationDecision;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class GestorController extends Controller
{
    public function pedidos(Request $request): View
    {
        $estado = $request->query('estado', 'PENDENTE');
        $estadosPermitidos = ['PENDENTE', 'APROVADA', 'RECUSADA', 'TODAS'];
        $tipoAtual = $request->query('tipo') === 'EVENTO' ? 'EVENTO' : '';

        if (! in_array($estado, $estadosPermitidos, true)) {
            $estado = 'PENDENTE';
        }

        $pedidosVisiveis = Pedido::query()
            ->when(Auth::user()->perfil !== 'ADMINISTRADOR', function ($query): void {
                $query->whereHas('espaco.gestores', function ($gestores): void {
                    $gestores->where('utilizadores.id', Auth::id());
                });
            });

        $pedidosFiltrados = (clone $pedidosVisiveis)
            ->when($tipoAtual === 'EVENTO', function ($query): void {
                $query->whereIn('tipo_utilizacao_id', DB::table('tipos_utilizacao')
                    ->where('codigo', 'EVENTO')
                    ->select('id'));
            })
            ->when($tipoAtual !== 'EVENTO' && $estado !== 'TODAS', function ($query) use ($estado): void {
                $query->where('estado', $estado);
            })
            ->with(['espaco', 'utilizador'])
            ->orderBy('inicio')
            ->get();
        $codigosTipos = DB::table('tipos_utilizacao')->pluck('codigo', 'id');
        $pedidosFiltrados->each(function (Pedido $pedido) use ($codigosTipos): void {
            $tipoUtilizacaoId = $pedido->tipo_utilizacao_id;
            $pedido->setAttribute(
                'tipo_utilizacao_codigo',
                $tipoUtilizacaoId === null ? null : ($codigosTipos[$tipoUtilizacaoId] ?? null),
            );
        });

        $aprovadasSemana = (clone $pedidosVisiveis)
            ->where('estado', 'APROVADA')
            ->whereBetween('inicio', [now()->startOfWeek(), now()->endOfWeek()])
            ->count();

        $indisponibilidades = DB::table('indisponibilidades')
            ->where('inicio', '<=', now())
            ->where('fim', '>', now())
            ->when(Auth::user()->perfil !== 'ADMINISTRADOR', function ($query): void {
                $query->whereIn('espaco_id', Espaco::query()
                    ->whereHas('gestores', function ($gestores): void {
                        $gestores->where('utilizadores.id', Auth::id());
                    })
                    ->select('id'));
            })
            ->count();

        return $this->reactPage('manager.requests', [
            'pedidos' => $pedidosFiltrados,
            'estadoAtual' => $estado,
            'tipoAtual' => $tipoAtual,
            'aprovadasSemana' => $aprovadasSemana,
            'indisponibilidades' => $indisponibilidades,
        ]);
    }

    public function mostrarRecusa(Pedido $pedido): View
    {
        $this->garantirAcessoAoEspaco($pedido);

        if (! in_array($pedido->estado, ['APROVADA', 'PENDENTE'], true)) {
            abort(404);
        }

        $pedido->load(['espaco', 'utilizador']);

        return $this->reactPage('manager.reject', ['pedido' => $pedido]);
    }

    public function mostrarMotivo(Pedido $pedido): View
    {
        $this->garantirAcessoAoEspaco($pedido);

        if (! in_array($pedido->estado, ['PENDENTE', 'RECUSADA'], true)) {
            abort(404);
        }

        $pedido->load(['espaco', 'utilizador']);

        return $this->reactPage('manager.reason', ['pedido' => $pedido]);
    }

    public function editarPedido(Pedido $pedido): View
    {
        $this->garantirAcessoAoEspaco($pedido);

        if (! in_array($pedido->estado, ['PENDENTE', 'RECUSADA'], true)) {
            abort(404);
        }

        $pedido->load(['espaco', 'utilizador']);

        return $this->reactPage('manager.edit-reservation', [
            'pedido' => $pedido,
            'espacos' => $this->espacosDoGestor(),
        ]);
    }

    public function atualizarPedido(Request $request, Pedido $pedido): RedirectResponse
    {
        $this->garantirAcessoAoEspaco($pedido);

        if (! in_array($pedido->estado, ['PENDENTE', 'RECUSADA'], true)) {
            abort(404);
        }

        $inicioRules = ['required', 'date'];

        if ($request->input('estado') === 'APROVADA') {
            $inicioRules[] = 'after:now';
        }

        $dados = $request->validate([
            'espaco_id' => ['required', 'integer', 'exists:espacos,id'],
            'inicio' => $inicioRules,
            'fim' => ['required', 'date', 'after:inicio'],
            'estado' => ['required', 'in:PENDENTE,APROVADA,RECUSADA'],
            'justificacao_decisao' => ['required_unless:estado,PENDENTE', 'nullable', 'string', 'min:3'],
        ]);

        $pedidoAtualizado = DB::transaction(function () use ($dados, $pedido): Pedido {
            $pedido = Pedido::query()->lockForUpdate()->findOrFail($pedido->id);

            if (! in_array($pedido->estado, ['PENDENTE', 'RECUSADA'], true)) {
                abort(404);
            }

            $espaco = Espaco::query()
                ->lockForUpdate()
                ->findOrFail($dados['espaco_id']);
            $this->garantirAcessoAoEspaco($espaco);

            if ($dados['estado'] !== 'RECUSADA') {
                if ($pedido->participantes > $espaco->capacidade) {
                    throw ValidationException::withMessages([
                        'espaco_id' => 'A sala escolhida não tem capacidade para esta reserva.',
                    ]);
                }

                $temIndisponibilidade = DB::table('indisponibilidades')
                    ->where('espaco_id', $espaco->id)
                    ->whereNotIn('motivo', ['Disponível', 'Cancelada'])
                    ->where('inicio', '<', $dados['fim'])
                    ->where('fim', '>', $dados['inicio'])
                    ->exists();

                if ($temIndisponibilidade) {
                    throw ValidationException::withMessages([
                        'espaco_id' => 'A sala está indisponível nesse período.',
                    ]);
                }

                $temConflito = Pedido::query()
                    ->where('id', '!=', $pedido->id)
                    ->where('espaco_id', $espaco->id)
                    ->whereIn('estado', ['PENDENTE', 'APROVADA'])
                    ->where('inicio', '<', $dados['fim'])
                    ->where('fim', '>', $dados['inicio'])
                    ->exists();

                if ($temConflito) {
                    throw ValidationException::withMessages([
                        'espaco_id' => 'Já existe um pedido ou uma reserva nesse período.',
                    ]);
                }
            }

            $estadoAnterior = $pedido->estado;
            $pedido->update([
                'espaco_id' => $espaco->id,
                'inicio' => $dados['inicio'],
                'fim' => $dados['fim'],
                'estado' => $dados['estado'],
                'decidido_por' => $dados['estado'] === 'PENDENTE' ? null : Auth::id(),
                'decidido_em' => $dados['estado'] === 'PENDENTE' ? null : now(),
                'justificacao_decisao' => $dados['estado'] === 'PENDENTE'
                    ? null
                    : $dados['justificacao_decisao'],
            ]);

            $this->registarAuditoria('decidir', 'reserva', $pedido->id, [
                'estado_anterior' => $estadoAnterior,
                'estado' => $dados['estado'],
                'espaco_id' => $espaco->id,
                'inicio' => $dados['inicio'],
                'fim' => $dados['fim'],
                'justificacao' => $dados['justificacao_decisao'] ?? null,
            ]);

            return $pedido;
        });

        if (in_array($dados['estado'], ['APROVADA', 'RECUSADA'], true)) {
            $pedidoAtualizado->utilizador->notify(new ReservationDecision(
                $dados['estado'],
                $dados['justificacao_decisao'],
            ));
        }

        return redirect($this->urlPedidos($pedidoAtualizado, $dados['estado']))
            ->with('sucesso', 'Reserva atualizada.');
    }

    public function ocupacao(Request $request): View
    {
        $periodo = $request->query('periodo', 'semana');
        $periodosPermitidos = ['semana', 'mes'];

        if (! in_array($periodo, $periodosPermitidos, true)) {
            $periodo = 'semana';
        }

        $inicioPeriodo = $periodo === 'mes' ? now()->startOfMonth() : now()->startOfWeek();
        $fimPeriodo = $periodo === 'mes' ? now()->endOfMonth() : now()->endOfWeek();
        $espacosVisiveis = Espaco::query()
            ->where('ativo', true)
            ->when(Auth::user()->perfil !== 'ADMINISTRADOR', function ($query): void {
                $query->whereHas('gestores', function ($gestores): void {
                    $gestores->where('utilizadores.id', Auth::id());
                });
            });
        $espacos = (clone $espacosVisiveis)
            ->when($request->filled('espaco'), function ($query) use ($request): void {
                $query->whereKey($request->integer('espaco'));
            })
            ->when($request->filled('tipo'), function ($query) use ($request): void {
                $query->where('tipo', $request->string('tipo')->toString());
            })
            ->orderBy('edificio')
            ->orderBy('nome')
            ->get();

        $reservas = Pedido::query()
            ->where('estado', 'APROVADA')
            ->where('inicio', '<', $fimPeriodo)
            ->where('fim', '>', $inicioPeriodo)
            ->whereIn('espaco_id', $espacos->pluck('id'))
            ->get(['espaco_id', 'inicio', 'fim']);

        $duracaoPeriodo = max(1, $inicioPeriodo->diffInHours($fimPeriodo));
        $ocupacao = $espacos->map(function ($espaco) use ($reservas, $inicioPeriodo, $fimPeriodo, $duracaoPeriodo): array {
            $horasReservadas = $reservas
                ->where('espaco_id', $espaco->id)
                ->sum(function ($reserva) use ($inicioPeriodo, $fimPeriodo): float {
                    $inicio = $reserva->inicio->greaterThan($inicioPeriodo) ? $reserva->inicio : $inicioPeriodo;
                    $fim = $reserva->fim->lessThan($fimPeriodo) ? $reserva->fim : $fimPeriodo;

                    return max(0, $inicio->diffInMinutes($fim) / 60);
                });

            return [
                'espaco' => $espaco,
                'percentagem' => min(100, (int) round(($horasReservadas / $duracaoPeriodo) * 100)),
            ];
        });

        return $this->reactPage('manager.occupancy', [
            'espacos' => (clone $espacosVisiveis)->orderBy('edificio')->orderBy('nome')->get(),
            'tipos' => (clone $espacosVisiveis)->whereNotNull('tipo')->distinct()->orderBy('tipo')->pluck('tipo'),
            'ocupacao' => $ocupacao,
            'periodo' => $periodo,
            'totalReservas' => $reservas->count(),
            'mediaOcupacao' => $ocupacao->count() > 0 ? (int) round($ocupacao->avg('percentagem')) : 0,
        ]);
    }

    public function indisponibilidades(Request $request): View
    {
        $estado = $request->query('estado', 'TODOS');
        $estadosPermitidos = ['CANCELADO', 'MANUTENCAO', 'INDISPONIVEL', 'DISPONIVEL', 'TODOS'];

        if (! in_array($estado, $estadosPermitidos, true)) {
            $estado = 'TODOS';
        }

        $espacosVisiveis = Espaco::query()
            ->where('ativo', true)
            ->when(Auth::user()->perfil !== 'ADMINISTRADOR', function ($query): void {
                $query->whereHas('gestores', function ($gestores): void {
                    $gestores->where('utilizadores.id', Auth::id());
                });
            });

        $registos = DB::table('indisponibilidades')
            ->join('espacos', 'espacos.id', '=', 'indisponibilidades.espaco_id')
            ->whereIn('indisponibilidades.espaco_id', (clone $espacosVisiveis)->select('id'))
            ->select('indisponibilidades.*', 'espacos.nome', 'espacos.edificio')
            ->orderBy('indisponibilidades.inicio')
            ->get()
            ->map(function (object $item): object {
                $item->estado = $this->estadoDaIndisponibilidade($item->motivo);

                return $item;
            });

        $agora = now();
        $espacosDisponiveis = (clone $espacosVisiveis)->get()->filter(function ($espaco) use ($registos, $agora): bool {
            return ! $registos->contains(function (object $registo) use ($espaco, $agora): bool {
                return (int) $registo->espaco_id === $espaco->id
                    && ! in_array($registo->estado, ['DISPONIVEL', 'CANCELADO'], true)
                    && Carbon::parse($registo->inicio)->lessThanOrEqualTo($agora)
                    && Carbon::parse($registo->fim)->greaterThan($agora);
            });
        })->map(function ($espaco): object {
            return (object) [
                'id' => null,
                'espaco_id' => $espaco->id,
                'nome' => $espaco->nome,
                'edificio' => $espaco->edificio,
                'inicio' => $espaco->created_at ?? now(),
                'fim' => now()->endOfDay(),
                'motivo' => 'Espaço disponível',
                'estado' => 'DISPONIVEL',
            ];
        });

        $indisponibilidades = $registos->merge($espacosDisponiveis);
        if ($estado !== 'TODOS') {
            $indisponibilidades = $indisponibilidades->filter(fn (object $item): bool => $item->estado === $estado);
        }

        return $this->reactPage('manager.unavailabilities', [
            'indisponibilidades' => $indisponibilidades,
            'estadoAtual' => $estado,
            'contagens' => [
                'DISPONIVEL' => $espacosDisponiveis->count(),
                'MANUTENCAO' => $registos->where('estado', 'MANUTENCAO')->count(),
                'INDISPONIVEL' => $registos->where('estado', 'INDISPONIVEL')->count(),
                'CANCELADO' => $registos->where('estado', 'CANCELADO')->count(),
            ],
        ]);
    }

    public function criarIndisponibilidade(): View
    {
        return $this->reactPage('manager.create-unavailability', [
            'espacos' => $this->espacosDoGestor(),
            'estados' => $this->estadosIndisponibilidade(),
        ]);
    }

    public function guardarIndisponibilidade(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'espaco_id' => ['required', 'integer', 'exists:espacos,id'],
            'inicio' => ['required', 'date'],
            'fim' => ['required', 'date', 'after:inicio'],
            'estado' => ['required', Rule::in(array_keys($this->estadosIndisponibilidade()))],
        ]);

        $this->garantirAcessoAoEspaco(Espaco::query()->findOrFail($dados['espaco_id']));

        if ($dados['estado'] === 'DISPONIVEL') {
            return redirect('/gestor/indisponibilidades')->with('sucesso', 'A sala permanece disponível.');
        }

        DB::transaction(function () use ($dados): void {
            $id = DB::table('indisponibilidades')->insertGetId([
                'espaco_id' => $dados['espaco_id'],
                'inicio' => $dados['inicio'],
                'fim' => $dados['fim'],
                'motivo' => $this->estadosIndisponibilidade()[$dados['estado']],
                'criado_por' => Auth::id(),
                'created_at' => now(),
            ]);

            $this->registarAuditoria('criar', 'indisponibilidade', (int) $id, $dados);
        });

        return redirect('/gestor/indisponibilidades')->with('sucesso', 'Indisponibilidade criada.');
    }

    public function apagarIndisponibilidade(int $indisponibilidade): RedirectResponse
    {
        $registo = DB::table('indisponibilidades')->where('id', $indisponibilidade)->first();

        abort_unless($registo !== null, 404);
        $this->garantirAcessoAoEspaco(Espaco::query()->findOrFail($registo->espaco_id));
        DB::transaction(function () use ($indisponibilidade, $registo): void {
            DB::table('indisponibilidades')
                ->where('id', $indisponibilidade)
                ->update(['motivo' => 'Cancelada']);

            $this->registarAuditoria('cancelar', 'indisponibilidade', $indisponibilidade, [
                'motivo_anterior' => $registo->motivo,
            ]);
        });

        return back()->with('sucesso', 'Indisponibilidade cancelada.');
    }

    public function editarIndisponibilidade(int $indisponibilidade): View
    {
        $registo = DB::table('indisponibilidades')->where('id', $indisponibilidade)->first();

        abort_unless($registo !== null, 404);
        $espaco = Espaco::query()->findOrFail($registo->espaco_id);
        $this->garantirAcessoAoEspaco($espaco);

        return $this->reactPage('manager.edit-unavailability', [
            'indisponibilidade' => $registo,
            'espacos' => $this->espacosDoGestor(),
            'estados' => $this->estadosIndisponibilidade(),
            'estadoAtual' => $this->estadoDaIndisponibilidade($registo->motivo),
        ]);
    }

    public function atualizarIndisponibilidade(Request $request, int $indisponibilidade): RedirectResponse
    {
        $registo = DB::table('indisponibilidades')->where('id', $indisponibilidade)->first();

        abort_unless($registo !== null, 404);
        $this->garantirAcessoAoEspaco(Espaco::query()->findOrFail($registo->espaco_id));

        $dados = $request->validate([
            'espaco_id' => ['required', 'integer', 'exists:espacos,id'],
            'inicio' => ['required', 'date'],
            'fim' => ['required', 'date', 'after:inicio'],
            'estado' => ['required', Rule::in(array_keys($this->estadosIndisponibilidade()))],
        ]);

        $this->garantirAcessoAoEspaco(Espaco::query()->findOrFail($dados['espaco_id']));

        if ($dados['estado'] === 'DISPONIVEL') {
            DB::transaction(function () use ($indisponibilidade, $registo): void {
                DB::table('indisponibilidades')
                    ->where('id', $indisponibilidade)
                    ->update(['motivo' => 'Disponível']);

                $this->registarAuditoria('marcar_disponivel', 'indisponibilidade', $indisponibilidade, [
                    'motivo_anterior' => $registo->motivo,
                ]);
            });

            return redirect('/gestor/indisponibilidades')->with('sucesso', 'A sala ficou disponível.');
        }

        DB::transaction(function () use ($indisponibilidade, $dados, $registo): void {
            DB::table('indisponibilidades')->where('id', $indisponibilidade)->update([
                'espaco_id' => $dados['espaco_id'],
                'inicio' => $dados['inicio'],
                'fim' => $dados['fim'],
                'motivo' => $this->estadosIndisponibilidade()[$dados['estado']],
            ]);

            $this->registarAuditoria('atualizar', 'indisponibilidade', $indisponibilidade, [
                'motivo_anterior' => $registo->motivo,
                ...$dados,
            ]);
        });

        return redirect('/gestor/indisponibilidades')->with('sucesso', 'Indisponibilidade atualizada.');
    }

    public function salas(): View
    {
        return $this->reactPage('manager.rooms', ['espacos' => $this->espacosDoGestor()->load('equipamentos')]);
    }

    public function criarSalaForm(): View
    {
        return $this->reactPage('manager.create-room');
    }

    public function criarSala(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'edificio' => ['required', 'string', 'max:100'],
            'nome' => ['required', 'string', 'max:100'],
            'tipo' => ['required', Rule::in(['SALA', 'LABORATORIO', 'AUDITORIO', 'ESPACO_ESTUDO'])],
            'capacidade' => ['required', 'integer', 'min:1'],
            'piso' => ['nullable', 'integer'],
            'descricao' => ['nullable', 'string'],
        ]);

        $dados['ativo'] = true;
        $espaco = Espaco::query()->create($dados);

        if (Auth::user()->perfil !== 'ADMINISTRADOR') {
            $espaco->gestores()->syncWithoutDetaching([Auth::id()]);
        }

        return redirect('/gestor/salas/'.$espaco->id.'/editar')->with('sucesso', 'Sala adicionada com sucesso.');
    }

    public function editarSala(Espaco $espaco): View
    {
        $this->garantirAcessoAoEspaco($espaco);

        return $this->reactPage('manager.edit-room', ['espaco' => $espaco->load('equipamentos')]);
    }

    public function adicionarEquipamento(Request $request, Espaco $espaco): RedirectResponse
    {
        $this->garantirAcessoAoEspaco($espaco);

        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:100'],
            'descricao' => ['nullable', 'string'],
            'reservavel' => ['nullable', 'boolean'],
        ]);

        $espaco->equipamentos()->create([
            'nome' => $dados['nome'],
            'descricao' => $dados['descricao'] ?? null,
            'reservavel' => $request->boolean('reservavel'),
            'ativo' => true,
        ]);

        return back()->with('sucesso', 'Equipamento adicionado à sala.');
    }

    public function atualizarSala(Request $request, Espaco $espaco): RedirectResponse
    {
        $this->garantirAcessoAoEspaco($espaco);

        $dados = $request->validate([
            'edificio' => ['required', 'string', 'max:100'],
            'nome' => ['required', 'string', 'max:100'],
            'tipo' => ['required', Rule::in(['SALA', 'LABORATORIO', 'AUDITORIO', 'ESPACO_ESTUDO'])],
            'capacidade' => ['required', 'integer', 'min:1'],
            'piso' => ['nullable', 'integer'],
            'descricao' => ['nullable', 'string'],
        ]);

        $espaco->update($dados);

        return redirect('/gestor/salas')->with('sucesso', 'Sala atualizada com sucesso.');
    }

    private function espacosDoGestor()
    {
        return Espaco::query()
            ->where('ativo', true)
            ->when(Auth::user()->perfil !== 'ADMINISTRADOR', function ($query): void {
                $query->whereHas('gestores', function ($gestores): void {
                    $gestores->where('utilizadores.id', Auth::id());
                });
            })
            ->orderBy('edificio')
            ->orderBy('nome')
            ->get();
    }

    private function estadosIndisponibilidade(): array
    {
        return [
            'DISPONIVEL' => 'Disponível',
            'INDISPONIVEL' => 'Indisponível',
            'CANCELADO' => 'Cancelada',
            'MANUTENCAO' => 'Manutenção',
        ];
    }

    private function estadoDaIndisponibilidade(?string $motivo): string
    {
        $motivo = mb_strtolower($motivo ?? '');

        return match (true) {
            str_contains($motivo, 'manuten') => 'MANUTENCAO',
            str_contains($motivo, 'cancel') => 'CANCELADO',
            str_contains($motivo, 'dispon') && ! str_contains($motivo, 'indispon') => 'DISPONIVEL',
            default => 'INDISPONIVEL',
        };
    }

    public function recusar(Request $request, Pedido $pedido): RedirectResponse
    {
        $this->garantirAcessoAoEspaco($pedido);

        if (! in_array($pedido->estado, ['APROVADA', 'PENDENTE'], true)) {
            abort(404);
        }

        $dados = $request->validate([
            'justificacao_decisao' => ['required', 'string', 'min:3'],
        ]);

        $pedido = DB::transaction(function () use ($pedido, $dados): Pedido {
            $pedido = Pedido::query()->lockForUpdate()->findOrFail($pedido->id);

            if (! in_array($pedido->estado, ['APROVADA', 'PENDENTE'], true)) {
                abort(404);
            }

            $estadoAnterior = $pedido->estado;
            $pedido->update([
                'estado' => 'RECUSADA',
                'decidido_por' => Auth::id(),
                'decidido_em' => now(),
                'justificacao_decisao' => $dados['justificacao_decisao'],
            ]);

            $this->registarAuditoria('recusar', 'reserva', $pedido->id, [
                'estado_anterior' => $estadoAnterior,
                'justificacao' => $dados['justificacao_decisao'],
            ]);

            return $pedido;
        });

        $pedido->utilizador->notify(new ReservationDecision(
            'RECUSADA',
            $dados['justificacao_decisao'],
        ));

        return redirect($this->urlPedidos($pedido, 'RECUSADA'))->with('sucesso', 'Pedido recusado.');
    }

    private function urlPedidos(Pedido $pedido, string $estado): string
    {
        $codigoTipo = $pedido->tipo_utilizacao_id === null
            ? null
            : DB::table('tipos_utilizacao')->where('id', $pedido->tipo_utilizacao_id)->value('codigo');

        return $codigoTipo === 'EVENTO' ? '/gestor?tipo=EVENTO' : '/gestor?estado='.$estado;
    }

    /**
     * @param  array<string, mixed>  $detalhes
     */
    private function registarAuditoria(string $acao, string $entidade, int $entidadeId, array $detalhes): void
    {
        DB::table('registos_auditoria')->insert([
            'utilizador_id' => Auth::id(),
            'acao' => $acao,
            'entidade' => $entidade,
            'entidade_id' => $entidadeId,
            'detalhes' => json_encode($detalhes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'ocorrido_em' => now(),
        ]);
    }

    private function garantirAcessoAoEspaco(Pedido|Espaco $registo): void
    {
        $espaco = $registo instanceof Pedido ? $registo->espaco : $registo;

        if (Auth::user()->perfil !== 'ADMINISTRADOR' && ! $espaco->gestores()->whereKey(Auth::id())->exists()) {
            abort(403);
        }
    }
}
