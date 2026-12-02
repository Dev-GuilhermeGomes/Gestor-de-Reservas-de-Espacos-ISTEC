<?php

namespace App\Http\Controllers;

use App\Models\Equipamento;
use App\Models\Espaco;
use App\Models\Pedido;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminController extends Controller
{
    private const PERFIS = ['UTILIZADOR', 'GESTOR_ESPACOS', 'ADMINISTRADOR'];

    private const TIPOS_ESPACO = ['SALA', 'LABORATORIO', 'AUDITORIO', 'ESPACO_ESTUDO'];

    public function espacos(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'estado' => ['nullable', Rule::in(['ativo', 'inativo', 'todos'])],
            'capacidade' => ['nullable', 'integer', 'min:1'],
        ]);
        $search = mb_strtolower($filters['q'] ?? '');

        $query = Espaco::query()
            ->with(['gestores:id,nome', 'equipamentos:id,espaco_id,nome'])
            ->when($search !== '', function (EloquentBuilder $query) use ($search): void {
                $query->where(function (EloquentBuilder $query) use ($search): void {
                    $query->whereRaw('LOWER(nome) LIKE ?', ['%'.$search.'%'])
                        ->orWhereRaw('LOWER(edificio) LIKE ?', ['%'.$search.'%'])
                        ->orWhereHas('gestores', function (EloquentBuilder $gestores) use ($search): void {
                            $gestores->whereRaw('LOWER(utilizadores.nome) LIKE ?', ['%'.$search.'%']);
                        });
                });
            })
            ->when(($filters['estado'] ?? 'todos') !== 'todos', function (EloquentBuilder $query) use ($filters): void {
                $query->where('ativo', ($filters['estado'] ?? 'todos') === 'ativo');
            })
            ->when(isset($filters['capacidade']), function (EloquentBuilder $query) use ($filters): void {
                $query->where('capacidade', '>=', $filters['capacidade']);
            })
            ->orderBy('edificio')
            ->orderBy('nome');

        return $this->reactPage('admin.spaces', [
            'espacos' => $query->paginate(10)->withQueryString(),
            'espacoEditando' => $request->filled('editar')
                ? Espaco::query()->with('gestores:id,nome')->findOrFail($request->integer('editar'))
                : null,
            'responsaveis' => User::query()
                ->where('perfil', 'GESTOR_ESPACOS')
                ->where('ativo', true)
                ->orderBy('nome')
                ->get(['id', 'nome']),
            'totalEspacos' => Espaco::query()->count(),
            'espacosAtivos' => Espaco::query()->where('ativo', true)->count(),
            'espacosDesativados' => Espaco::query()->where('ativo', false)->count(),
            'tiposEspaco' => self::TIPOS_ESPACO,
            'filtros' => $filters,
        ]);
    }

    public function guardarEspaco(Request $request): RedirectResponse
    {
        $dados = $this->validarEspaco($request);
        $this->validarResponsavel($dados['responsavel_id'] ?? null);

        $espaco = DB::transaction(function () use ($dados): Espaco {
            $espaco = Espaco::query()->create([
                'edificio' => $dados['edificio'],
                'nome' => $dados['nome'],
                'tipo' => $dados['tipo'],
                'capacidade' => $dados['capacidade'],
                'piso' => $dados['piso'] ?? 0,
                'descricao' => $dados['descricao'] ?? null,
                'ativo' => $dados['ativo'],
            ]);

            $espaco->gestores()->sync($dados['responsavel_id'] ? [$dados['responsavel_id']] : []);
            $this->registarAuditoria('CRIOU', 'ESPACO', $espaco->id, $dados);

            return $espaco;
        });

        return redirect('/admin/espacos?editar='.$espaco->id)->with('sucesso', 'Espaço criado com sucesso.');
    }

    public function atualizarEspaco(Request $request, Espaco $espaco): RedirectResponse
    {
        $dados = $this->validarEspaco($request, $espaco);
        $this->validarResponsavel($dados['responsavel_id'] ?? null);

        DB::transaction(function () use ($dados, $espaco): void {
            $espaco->update([
                'edificio' => $dados['edificio'],
                'nome' => $dados['nome'],
                'tipo' => $dados['tipo'],
                'capacidade' => $dados['capacidade'],
                'piso' => $dados['piso'] ?? 0,
                'descricao' => $dados['descricao'] ?? null,
                'ativo' => $dados['ativo'],
            ]);
            $espaco->gestores()->sync($dados['responsavel_id'] ? [$dados['responsavel_id']] : []);
            $this->registarAuditoria('ATUALIZOU', 'ESPACO', $espaco->id, $dados);
        });

        return redirect('/admin/espacos?editar='.$espaco->id)->with('sucesso', 'Espaço atualizado com sucesso.');
    }

    public function desativarEspaco(Espaco $espaco): RedirectResponse
    {
        $this->alterarEstadoEspaco($espaco, false);

        return redirect('/admin/espacos/'.$espaco->id.'/historico')->with('sucesso', 'Espaço desativado. O histórico de utilização foi preservado.');
    }

    public function ativarEspaco(Espaco $espaco): RedirectResponse
    {
        $this->alterarEstadoEspaco($espaco, true);

        return redirect('/admin/espacos?editar='.$espaco->id)->with('sucesso', 'Espaço reativado.');
    }

    public function historicoEspaco(Espaco $espaco): View
    {
        return $this->reactPage('admin.space-history', [
            'espaco' => $espaco->load('gestores:id,nome'),
            'reservas' => Pedido::query()
                ->with('utilizador:id,nome')
                ->where('espaco_id', $espaco->id)
                ->orderByDesc('inicio')
                ->paginate(10)
                ->withQueryString(),
        ]);
    }

    public function equipamentos(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'estado' => ['nullable', Rule::in(['ativo', 'inativo', 'todos'])],
            'reservavel' => ['nullable', Rule::in(['sim', 'nao', 'todos'])],
        ]);
        $search = mb_strtolower($filters['q'] ?? '');

        $query = Equipamento::query()
            ->with('espaco:id,nome,edificio')
            ->when($search !== '', function (EloquentBuilder $query) use ($search): void {
                $query->where(function (EloquentBuilder $query) use ($search): void {
                    $query->whereRaw('LOWER(nome) LIKE ?', ['%'.$search.'%'])
                        ->orWhereRaw('LOWER(descricao) LIKE ?', ['%'.$search.'%'])
                        ->orWhereHas('espaco', function (EloquentBuilder $espacos) use ($search): void {
                            $espacos->whereRaw('LOWER(nome) LIKE ?', ['%'.$search.'%'])
                                ->orWhereRaw('LOWER(edificio) LIKE ?', ['%'.$search.'%']);
                        });
                });
            })
            ->when(($filters['estado'] ?? 'todos') !== 'todos', function (EloquentBuilder $query) use ($filters): void {
                $query->where('ativo', ($filters['estado'] ?? 'todos') === 'ativo');
            })
            ->when(($filters['reservavel'] ?? 'todos') !== 'todos', function (EloquentBuilder $query) use ($filters): void {
                $query->where('reservavel', ($filters['reservavel'] ?? 'todos') === 'sim');
            })
            ->orderBy('nome');

        return $this->reactPage('admin.equipment', [
            'equipamentos' => $query->paginate(10)->withQueryString(),
            'equipamentoEditando' => $request->filled('editar')
                ? Equipamento::query()->findOrFail($request->integer('editar'))
                : null,
            'espacos' => Espaco::query()->where('ativo', true)->orderBy('edificio')->orderBy('nome')->get(['id', 'edificio', 'nome']),
            'totalEquipamentos' => Equipamento::query()->count(),
            'equipamentosAtivos' => Equipamento::query()->where('ativo', true)->count(),
            'equipamentosReservaveis' => Equipamento::query()->where('reservavel', true)->where('ativo', true)->count(),
            'filtros' => $filters,
        ]);
    }

    public function guardarEquipamento(Request $request): RedirectResponse
    {
        $dados = $this->validarEquipamento($request);
        $equipamento = DB::transaction(function () use ($dados): Equipamento {
            $equipamento = Equipamento::query()->create($dados);
            $this->registarAuditoria('CRIOU', 'EQUIPAMENTO', $equipamento->id, $dados);

            return $equipamento;
        });

        return redirect('/admin/equipamentos?editar='.$equipamento->id)->with('sucesso', 'Equipamento criado com sucesso.');
    }

    public function atualizarEquipamento(Request $request, Equipamento $equipamento): RedirectResponse
    {
        $dados = $this->validarEquipamento($request);
        DB::transaction(function () use ($dados, $equipamento): void {
            $equipamento->update($dados);
            $this->registarAuditoria('ATUALIZOU', 'EQUIPAMENTO', $equipamento->id, $dados);
        });

        return redirect('/admin/equipamentos?editar='.$equipamento->id)->with('sucesso', 'Equipamento atualizado com sucesso.');
    }

    public function utilizadores(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'perfil' => ['nullable', Rule::in([...self::PERFIS, 'todos'])],
            'estado' => ['nullable', Rule::in(['ativo', 'inativo', 'todos'])],
        ]);
        $search = mb_strtolower($filters['q'] ?? '');

        $query = User::query()
            ->select(['id', 'nome', 'email', 'perfil', 'ativo'])
            ->when($search !== '', function (EloquentBuilder $query) use ($search): void {
                $query->where(function (EloquentBuilder $query) use ($search): void {
                    $query->whereRaw('LOWER(nome) LIKE ?', ['%'.$search.'%'])
                        ->orWhereRaw('LOWER(email) LIKE ?', ['%'.$search.'%'])
                        ->orWhereRaw('LOWER(perfil) LIKE ?', ['%'.$search.'%']);
                });
            })
            ->when(($filters['perfil'] ?? 'todos') !== 'todos', function (EloquentBuilder $query) use ($filters): void {
                $query->where('perfil', $filters['perfil']);
            })
            ->when(($filters['estado'] ?? 'todos') !== 'todos', function (EloquentBuilder $query) use ($filters): void {
                $query->where('ativo', ($filters['estado'] ?? 'todos') === 'ativo');
            })
            ->orderBy('nome');

        return $this->reactPage('admin.users', [
            'utilizadores' => $query->paginate(10)->withQueryString(),
            'utilizadorEditando' => $request->filled('editar')
                ? User::query()->select(['id', 'nome', 'email', 'perfil', 'ativo'])->findOrFail($request->integer('editar'))
                : null,
            'totalUtilizadores' => User::query()->count(),
            'administradores' => User::query()->where('perfil', 'ADMINISTRADOR')->where('ativo', true)->count(),
            'gestores' => User::query()->where('perfil', 'GESTOR_ESPACOS')->where('ativo', true)->count(),
            'filtros' => $filters,
        ]);
    }

    public function guardarUtilizador(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', 'unique:utilizadores,email'],
            'password' => ['required', 'string', 'min:12', 'max:255'],
            'perfil' => ['required', Rule::in(self::PERFIS)],
        ]);

        $utilizador = DB::transaction(function () use ($dados): User {
            $utilizador = User::query()->create([
                'nome' => $dados['nome'],
                'email' => $dados['email'],
                'password' => $dados['password'],
                'perfil' => $dados['perfil'],
                'ativo' => true,
            ]);
            $this->registarAuditoria('CRIOU', 'UTILIZADOR', $utilizador->id, [
                'nome' => $utilizador->nome,
                'email' => $utilizador->email,
                'perfil' => $utilizador->perfil,
            ]);

            return $utilizador;
        });

        return redirect('/admin/utilizadores?editar='.$utilizador->id)->with('sucesso', 'Utilizador criado com sucesso.');
    }

    public function atualizarUtilizador(Request $request, User $utilizador): RedirectResponse
    {
        $dados = $request->validate([
            'perfil' => ['required', Rule::in(self::PERFIS)],
            'ativo' => ['required', 'boolean'],
        ]);
        $dados['ativo'] = $request->boolean('ativo');

        DB::transaction(function () use ($dados, $utilizador): void {
            $utilizador = User::query()->whereKey($utilizador->id)->lockForUpdate()->firstOrFail();

            if (
                $utilizador->perfil === 'ADMINISTRADOR'
                && $utilizador->ativo
                && ($dados['perfil'] !== 'ADMINISTRADOR' || ! $dados['ativo'])
            ) {
                $administradoresAtivos = User::query()
                    ->where('perfil', 'ADMINISTRADOR')
                    ->where('ativo', true)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get(['id']);

                if ($administradoresAtivos->count() <= 1) {
                    throw ValidationException::withMessages([
                        'perfil' => 'Não é possível remover ou desativar o último administrador ativo.',
                    ]);
                }
            }

            $utilizador->update($dados);
            $this->registarAuditoria('ATUALIZOU_PERFIL', 'UTILIZADOR', $utilizador->id, $dados);
        });

        return redirect('/admin/utilizadores?editar='.$utilizador->id)->with('sucesso', 'Perfil do utilizador atualizado.');
    }

    public function ocupacao(Request $request): View
    {
        return $this->reactPage('admin.occupancy', $this->dadosOcupacao($request));
    }

    public function relatorios(Request $request): View
    {
        return $this->reactPage('admin.reports', $this->dadosOcupacao($request));
    }

    public function exportacao(Request $request): View
    {
        $tipo = $request->query('tipo', 'reservas');
        $tiposPermitidos = ['reservas', 'espacos', 'equipamentos', 'utilizadores', 'ocupacao', 'auditoria'];
        abort_unless(in_array($tipo, $tiposPermitidos, true), 404);

        $dados = $this->dadosCsv($request, $tipo, 5);

        return $this->reactPage('admin.export', [
            'tipo' => $tipo,
            'tipos' => $tiposPermitidos,
            'cabecalhos' => $dados['cabecalhos'],
            'linhas' => $dados['linhas'],
            'filtros' => $request->query(),
        ]);
    }

    public function auditoria(Request $request): View
    {
        $query = $this->consultaAuditoria($request);
        $registos = $query->orderByDesc('registos_auditoria.ocorrido_em')
            ->orderByDesc('registos_auditoria.id')
            ->paginate(10)
            ->withQueryString();

        $registos->getCollection()->transform(function (object $registo): object {
            $registo->detalhes = $this->decodificarDetalhes($registo->detalhes);

            return $registo;
        });

        $selecionado = null;
        if ($request->filled('registo')) {
            $selecionado = DB::table('registos_auditoria')
                ->leftJoin('utilizadores', 'utilizadores.id', '=', 'registos_auditoria.utilizador_id')
                ->select('registos_auditoria.*', 'utilizadores.nome as autor')
                ->where('registos_auditoria.id', $request->integer('registo'))
                ->first();

            abort_unless($selecionado !== null, 404);
            $selecionado->detalhes = $this->decodificarDetalhes($selecionado->detalhes);
        }

        return $this->reactPage('admin.audit', [
            'registos' => $registos,
            'registoSelecionado' => $selecionado,
            'totalRegistos' => DB::table('registos_auditoria')->count(),
            'registosRecentes' => DB::table('registos_auditoria')->where('ocorrido_em', '>=', now()->subDays(30))->count(),
            'alteracoesEspacos' => DB::table('registos_auditoria')->where('entidade', 'ESPACO')->where('ocorrido_em', '>=', now()->subDays(30))->count(),
            'alteracoesEquipamentos' => DB::table('registos_auditoria')->where('entidade', 'EQUIPAMENTO')->where('ocorrido_em', '>=', now()->subDays(30))->count(),
            'alteracoesPerfis' => DB::table('registos_auditoria')->where('entidade', 'UTILIZADOR')->where('ocorrido_em', '>=', now()->subDays(30))->count(),
            'filtros' => $request->only(['q', 'entidade', 'inicio', 'fim']),
        ]);
    }

    public function exportar(Request $request, string $tipo): StreamedResponse
    {
        $tiposPermitidos = ['reservas', 'espacos', 'equipamentos', 'utilizadores', 'ocupacao', 'auditoria'];
        abort_unless(in_array($tipo, $tiposPermitidos, true), 404);
        $dados = $this->dadosCsv($request, $tipo);
        $nomeFicheiro = 'istec-'.$tipo.'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($dados): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                throw new RuntimeException('Não foi possível iniciar a exportação CSV.');
            }

            try {
                if (fwrite($stream, "\xEF\xBB\xBF") === false) {
                    throw new RuntimeException('Não foi possível escrever a codificação UTF-8 no ficheiro CSV.');
                }

                $this->escreverLinhaCsv($stream, $dados['cabecalhos']);
                foreach ($dados['linhas'] as $linha) {
                    $this->escreverLinhaCsv($stream, $linha);
                }
            } finally {
                fclose($stream);
            }
        }, $nomeFicheiro, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validarEspaco(Request $request, ?Espaco $espaco = null): array
    {
        $nomeUnicoPorEdificio = Rule::unique('espacos', 'nome')
            ->where(function (QueryBuilder $query) use ($request): void {
                $query->where('edificio', $request->input('edificio'));
            });

        if ($espaco !== null) {
            $nomeUnicoPorEdificio->ignore($espaco);
        }

        return $request->validate([
            'edificio' => ['required', 'string', 'max:100'],
            'nome' => ['required', 'string', 'max:100', $nomeUnicoPorEdificio],
            'tipo' => ['required', Rule::in(self::TIPOS_ESPACO)],
            'capacidade' => ['required', 'integer', 'min:1'],
            'piso' => ['nullable', 'integer'],
            'descricao' => ['nullable', 'string', 'max:2000'],
            'ativo' => ['required', 'boolean'],
            'responsavel_id' => ['nullable', 'integer', 'exists:utilizadores,id'],
        ]);
    }

    private function validarResponsavel(?int $responsavelId): void
    {
        if (
            $responsavelId !== null
            && ! User::query()
                ->whereKey($responsavelId)
                ->where('perfil', 'GESTOR_ESPACOS')
                ->where('ativo', true)
                ->exists()
        ) {
            throw ValidationException::withMessages([
                'responsavel_id' => 'Escolha um gestor de espaços ativo.',
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function validarEquipamento(Request $request): array
    {
        return $request->validate([
            'nome' => ['required', 'string', 'max:100'],
            'descricao' => ['nullable', 'string', 'max:2000'],
            'espaco_id' => ['nullable', 'integer', 'exists:espacos,id'],
            'reservavel' => ['required', 'boolean'],
            'ativo' => ['required', 'boolean'],
        ]);
    }

    private function alterarEstadoEspaco(Espaco $espaco, bool $ativo): void
    {
        DB::transaction(function () use ($ativo, $espaco): void {
            $espaco->update(['ativo' => $ativo]);
            $this->registarAuditoria($ativo ? 'REATIVOU' : 'DESATIVOU', 'ESPACO', $espaco->id, [
                'nome' => $espaco->nome,
                'ativo' => $ativo,
            ]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function dadosOcupacao(Request $request): array
    {
        $filters = $request->validate([
            'inicio' => ['nullable', 'date'],
            'fim' => ['nullable', 'date'],
            'edificio' => ['nullable', 'string', 'max:100'],
            'piso' => ['nullable', 'integer'],
            'tipo' => ['nullable', Rule::in(self::TIPOS_ESPACO)],
        ]);

        $inicio = isset($filters['inicio'])
            ? Carbon::parse($filters['inicio'])->startOfDay()
            : (isset($filters['fim']) ? Carbon::parse($filters['fim'])->subDays(29)->startOfDay() : now()->subDays(29)->startOfDay());
        $fim = isset($filters['fim']) ? Carbon::parse($filters['fim'])->endOfDay() : now()->endOfDay();

        if ($fim->lessThan($inicio)) {
            throw ValidationException::withMessages(['fim' => 'A data final deve ser igual ou posterior à data inicial.']);
        }

        $fimExclusivo = $fim->copy()->addMicrosecond();
        $horasPeriodo = max(1, $inicio->diffInMinutes($fimExclusivo) / 60);
        $espacos = Espaco::query()
            ->when(isset($filters['edificio']) && $filters['edificio'] !== '', function (EloquentBuilder $query) use ($filters): void {
                $query->where('edificio', $filters['edificio']);
            })
            ->when(isset($filters['piso']) && $filters['piso'] !== '', function (EloquentBuilder $query) use ($filters): void {
                $query->where('piso', $filters['piso']);
            })
            ->when(isset($filters['tipo']) && $filters['tipo'] !== '', function (EloquentBuilder $query) use ($filters): void {
                $query->where('tipo', $filters['tipo']);
            })
            ->with('gestores:id,nome')
            ->orderBy('edificio')
            ->orderBy('piso')
            ->orderBy('nome')
            ->get();

        $reservas = Pedido::query()
            ->whereIn('espaco_id', $espacos->modelKeys())
            ->where('estado', 'APROVADA')
            ->where('inicio', '<', $fimExclusivo)
            ->where('fim', '>', $inicio)
            ->orderBy('inicio')
            ->get(['id', 'espaco_id', 'inicio', 'fim']);

        $linhas = $espacos->map(function (Espaco $espaco) use ($horasPeriodo, $inicio, $fimExclusivo, $reservas): array {
            $reservasDoEspaco = $reservas->where('espaco_id', $espaco->id);
            $horasReservadas = $reservasDoEspaco->sum(function (Pedido $reserva) use ($inicio, $fimExclusivo): float {
                $inicioReserva = $reserva->inicio->greaterThan($inicio) ? $reserva->inicio : $inicio;
                $fimReserva = $reserva->fim->lessThan($fimExclusivo) ? $reserva->fim : $fimExclusivo;

                return max(0, $inicioReserva->diffInMinutes($fimReserva) / 60);
            });

            return [
                'espaco' => $espaco,
                'reservas' => $reservasDoEspaco->count(),
                'horasReservadas' => round($horasReservadas, 1),
                'horasDisponiveis' => round($horasPeriodo, 1),
                'ocupacao' => round(($horasReservadas / $horasPeriodo) * 100, 1),
                'conflitos' => $this->contarConflitos($reservasDoEspaco),
            ];
        });

        $horasReservadasTotais = $linhas->sum('horasReservadas');
        $horasDisponiveisTotais = $horasPeriodo * $espacos->count();
        $grupos = $linhas->groupBy(function (array $linha): string {
            $espaco = $linha['espaco'];

            return $espaco->edificio.'|'.($espaco->piso ?? '').'|'.$espaco->tipo;
        })->map(function (Collection $grupo): array {
            /** @var Espaco $primeiroEspaco */
            $primeiroEspaco = $grupo->first()['espaco'];
            $horasReservadas = $grupo->sum('horasReservadas');
            $horasDisponiveis = $grupo->sum('horasDisponiveis');

            return [
                'edificio' => $primeiroEspaco->edificio,
                'piso' => $primeiroEspaco->piso,
                'tipo' => $primeiroEspaco->tipo,
                'espacos' => $grupo->count(),
                'capacidade' => $grupo->sum(fn (array $linha): int => $linha['espaco']->capacidade),
                'horasReservadas' => round($horasReservadas, 1),
                'horasDisponiveis' => round($horasDisponiveis, 1),
                'ocupacao' => $horasDisponiveis > 0 ? round(($horasReservadas / $horasDisponiveis) * 100, 1) : 0,
            ];
        })->values();

        return [
            'linhas' => $linhas,
            'grupos' => $grupos,
            'inicio' => $inicio->toDateString(),
            'fim' => $fim->toDateString(),
            'filtros' => $filters,
            'opcoesEdificios' => Espaco::query()->distinct()->orderBy('edificio')->pluck('edificio'),
            'opcoesPisos' => Espaco::query()->whereNotNull('piso')->distinct()->orderBy('piso')->pluck('piso'),
            'opcoesTipos' => self::TIPOS_ESPACO,
            'totalEspacos' => $espacos->count(),
            'totalReservas' => $reservas->count(),
            'horasReservadas' => round($horasReservadasTotais, 1),
            'horasDisponiveis' => round($horasDisponiveisTotais, 1),
            'ocupacaoGlobal' => $horasDisponiveisTotais > 0
                ? round(($horasReservadasTotais / $horasDisponiveisTotais) * 100, 1)
                : 0,
            'conflitos' => $linhas->sum('conflitos'),
        ];
    }

    private function contarConflitos(Collection $reservas): int
    {
        $reservas = $reservas->sortBy('inicio')->values();
        $conflitos = 0;
        $total = $reservas->count();

        for ($indice = 0; $indice < $total; $indice++) {
            $reservaAtual = $reservas[$indice];

            for ($seguinte = $indice + 1; $seguinte < $total; $seguinte++) {
                if (! $reservas[$seguinte]->inicio->lessThan($reservaAtual->fim)) {
                    break;
                }

                $conflitos++;
            }
        }

        return $conflitos;
    }

    private function consultaAuditoria(Request $request): QueryBuilder
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'entidade' => ['nullable', Rule::in(['ESPACO', 'EQUIPAMENTO', 'UTILIZADOR', 'RESERVA'])],
            'inicio' => ['nullable', 'date'],
            'fim' => ['nullable', 'date'],
        ]);
        $inicio = isset($filters['inicio']) ? Carbon::parse($filters['inicio'])->startOfDay() : null;
        $fim = isset($filters['fim']) ? Carbon::parse($filters['fim'])->endOfDay() : null;

        if ($inicio !== null && $fim !== null && $fim->lessThan($inicio)) {
            throw ValidationException::withMessages(['fim' => 'A data final deve ser igual ou posterior à data inicial.']);
        }

        $search = mb_strtolower($filters['q'] ?? '');

        return DB::table('registos_auditoria')
            ->leftJoin('utilizadores', 'utilizadores.id', '=', 'registos_auditoria.utilizador_id')
            ->select('registos_auditoria.*', 'utilizadores.nome as autor')
            ->when($search !== '', function (QueryBuilder $query) use ($search): void {
                $pattern = '%'.$search.'%';
                $query->where(function (QueryBuilder $query) use ($pattern): void {
                    $query->whereRaw('LOWER(registos_auditoria.acao) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(registos_auditoria.entidade) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(utilizadores.nome) LIKE ?', [$pattern]);
                });
            })
            ->when(isset($filters['entidade']) && $filters['entidade'] !== '', function (QueryBuilder $query) use ($filters): void {
                $query->where('registos_auditoria.entidade', $filters['entidade']);
            })
            ->when($inicio !== null, function (QueryBuilder $query) use ($inicio): void {
                $query->where('registos_auditoria.ocorrido_em', '>=', $inicio);
            })
            ->when($fim !== null, function (QueryBuilder $query) use ($fim): void {
                $query->where('registos_auditoria.ocorrido_em', '<=', $fim);
            });
    }

    /**
     * @return array{cabecalhos: array<int, string>, linhas: array<int, array<int, mixed>>}
     */
    private function dadosCsv(Request $request, string $tipo, ?int $limite = null): array
    {
        if ($tipo === 'ocupacao') {
            $dados = $this->dadosOcupacao($request);

            return [
                'cabecalhos' => ['Edifício', 'Piso', 'Tipo', 'Espaços', 'Capacidade', 'Horas reservadas', 'Horas disponíveis', 'Ocupação (%)'],
                'linhas' => $dados['grupos']->take($limite ?? PHP_INT_MAX)->map(fn (array $linha): array => [
                    $linha['edificio'],
                    $linha['piso'],
                    $linha['tipo'],
                    $linha['espacos'],
                    $linha['capacidade'],
                    $linha['horasReservadas'],
                    $linha['horasDisponiveis'],
                    $linha['ocupacao'],
                ])->all(),
            ];
        }

        if ($tipo === 'espacos') {
            $query = Espaco::query()->with('gestores:id,nome')->orderBy('edificio')->orderBy('nome');
            $filters = $request->validate(['q' => ['nullable', 'string', 'max:120']]);
            if (($filters['q'] ?? '') !== '') {
                $search = '%'.mb_strtolower($filters['q']).'%';
                $query->where(function (EloquentBuilder $query) use ($search): void {
                    $query->whereRaw('LOWER(nome) LIKE ?', [$search])->orWhereRaw('LOWER(edificio) LIKE ?', [$search]);
                });
            }
            $espacos = $query->limit($limite ?? PHP_INT_MAX)->get();

            return [
                'cabecalhos' => ['ID', 'Edifício', 'Espaço', 'Tipo', 'Piso', 'Capacidade', 'Responsável', 'Estado'],
                'linhas' => $espacos->map(fn (Espaco $espaco): array => [
                    $espaco->id,
                    $espaco->edificio,
                    $espaco->nome,
                    $espaco->tipo,
                    $espaco->piso,
                    $espaco->capacidade,
                    $espaco->gestores->first()?->nome,
                    $espaco->ativo ? 'Ativo' : 'Desativado',
                ])->all(),
            ];
        }

        if ($tipo === 'equipamentos') {
            $equipamentos = Equipamento::query()
                ->with('espaco:id,nome,edificio')
                ->orderBy('nome')
                ->limit($limite ?? PHP_INT_MAX)
                ->get();

            return [
                'cabecalhos' => ['ID', 'Equipamento', 'Espaço associado', 'Reservável', 'Estado', 'Descrição'],
                'linhas' => $equipamentos->map(fn (Equipamento $equipamento): array => [
                    $equipamento->id,
                    $equipamento->nome,
                    $equipamento->espaco?->nomeCompleto ?? 'Autónomo',
                    $equipamento->reservavel ? 'Sim' : 'Não',
                    $equipamento->ativo ? 'Ativo' : 'Desativado',
                    $equipamento->descricao,
                ])->all(),
            ];
        }

        if ($tipo === 'utilizadores') {
            $utilizadores = User::query()
                ->select(['id', 'nome', 'email', 'perfil', 'ativo'])
                ->orderBy('nome')
                ->limit($limite ?? PHP_INT_MAX)
                ->get();

            return [
                'cabecalhos' => ['ID', 'Nome', 'E-mail', 'Perfil', 'Estado'],
                'linhas' => $utilizadores->map(fn (User $utilizador): array => [
                    $utilizador->id,
                    $utilizador->nome,
                    $utilizador->email,
                    $utilizador->perfil,
                    $utilizador->ativo ? 'Ativo' : 'Desativado',
                ])->all(),
            ];
        }

        if ($tipo === 'auditoria') {
            $registos = $this->consultaAuditoria($request)
                ->orderByDesc('registos_auditoria.ocorrido_em')
                ->limit($limite ?? PHP_INT_MAX)
                ->get();

            return [
                'cabecalhos' => ['ID', 'Autor', 'Ação', 'Entidade', 'ID da entidade', 'Data/hora', 'Detalhes'],
                'linhas' => $registos->map(fn (object $registo): array => [
                    $registo->id,
                    $registo->autor,
                    $registo->acao,
                    $registo->entidade,
                    $registo->entidade_id,
                    $registo->ocorrido_em,
                    is_string($registo->detalhes) ? $registo->detalhes : json_encode($registo->detalhes, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                ])->all(),
            ];
        }

        $filters = $request->validate([
            'inicio' => ['nullable', 'date'],
            'fim' => ['nullable', 'date'],
            'espaco_id' => ['nullable', 'integer', 'min:1', 'exists:espacos,id'],
            'estado' => ['nullable', Rule::in(['PENDENTE', 'APROVADA', 'RECUSADA', 'REAGENDAMENTO_PROPOSTO', 'CANCELADA', 'CONCLUIDA'])],
        ]);
        $inicio = isset($filters['inicio']) ? Carbon::parse($filters['inicio'])->startOfDay() : null;
        $fim = isset($filters['fim']) ? Carbon::parse($filters['fim'])->endOfDay() : null;

        if ($inicio !== null && $fim !== null && $fim->lessThan($inicio)) {
            throw ValidationException::withMessages(['fim' => 'A data final deve ser igual ou posterior à data inicial.']);
        }

        $query = Pedido::query()
            ->leftJoin('espacos', 'espacos.id', '=', 'reservas.espaco_id')
            ->leftJoin('utilizadores', 'utilizadores.id', '=', 'reservas.utilizador_id')
            ->select([
                'reservas.id',
                'reservas.inicio',
                'reservas.fim',
                'reservas.estado',
                'reservas.participantes',
                'espacos.nome as espaco',
                'espacos.edificio',
                'utilizadores.nome as utilizador',
            ])
            ->orderByDesc('reservas.inicio');

        if ($inicio !== null) {
            $query->where('reservas.inicio', '>=', $inicio);
        }
        if ($fim !== null) {
            $query->where('reservas.inicio', '<=', $fim);
        }
        if (isset($filters['espaco_id'])) {
            $query->where('reservas.espaco_id', $filters['espaco_id']);
        }
        if (isset($filters['estado'])) {
            $query->where('reservas.estado', $filters['estado']);
        }

        $reservas = $query->limit($limite ?? PHP_INT_MAX)->get();

        return [
            'cabecalhos' => ['ID', 'Data', 'Hora', 'Espaço', 'Edifício', 'Responsável', 'Participantes', 'Estado'],
            'linhas' => $reservas->map(fn (object $reserva): array => [
                $reserva->id,
                Carbon::parse($reserva->inicio)->format('d/m/Y'),
                Carbon::parse($reserva->inicio)->format('H:i').'–'.Carbon::parse($reserva->fim)->format('H:i'),
                $reserva->espaco,
                $reserva->edificio,
                $reserva->utilizador,
                $reserva->participantes,
                $reserva->estado,
            ])->all(),
        ];
    }

    private function registarAuditoria(string $acao, string $entidade, int $entidadeId, array $detalhes): void
    {
        DB::table('registos_auditoria')->insert([
            'utilizador_id' => Auth::id(),
            'acao' => $acao,
            'entidade' => $entidade,
            'entidade_id' => $entidadeId,
            'detalhes' => json_encode($detalhes, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'ocorrido_em' => now(),
        ]);
    }

    private function decodificarDetalhes(mixed $detalhes): array
    {
        if (is_array($detalhes)) {
            return $detalhes;
        }

        if (! is_string($detalhes) || $detalhes === '') {
            return [];
        }

        $dados = json_decode($detalhes, true, 512, JSON_THROW_ON_ERROR);

        return is_array($dados) ? $dados : [];
    }

    /**
     * @param  resource  $stream
     * @param  array<int, mixed>  $linha
     */
    private function escreverLinhaCsv($stream, array $linha): void
    {
        $valores = array_map(function (mixed $valor): string {
            if ($valor === null) {
                return '';
            }

            $texto = (string) $valor;
            if (is_string($valor) && preg_match('/^[\s]*[=+\-@]/u', $texto) === 1) {
                return "'".$texto;
            }

            return $texto;
        }, $linha);

        if (fputcsv($stream, $valores, ',', '"', '') === false) {
            throw new RuntimeException('Não foi possível escrever uma linha do ficheiro CSV.');
        }
    }
}
