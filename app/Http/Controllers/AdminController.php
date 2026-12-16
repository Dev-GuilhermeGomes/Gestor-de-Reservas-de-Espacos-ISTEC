<?php

namespace App\Http\Controllers;

use App\Models\Equipamento;
use App\Models\Espaco;
use App\Models\Pedido;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminController extends Controller
{
    public function index(): View
    {
        return $this->reactPage('admin.dashboard', [
            'totalEspacos' => Espaco::query()->count(),
            'espacosAtivos' => Espaco::query()->where('ativo', true)->count(),
            'utilizadoresAtivos' => User::query()->where('ativo', true)->count(),
            'reservasPendentes' => Pedido::query()->where('estado', 'PENDENTE')->count(),
        ]);
    }

    public function spaces(): View
    {
        return $this->reactPage('admin.spaces', [
            'espacos' => Espaco::query()->withCount('equipamentos')->orderBy('edificio')->orderBy('nome')->get(),
        ]);
    }

    public function createSpace(): View
    {
        return $this->reactPage('admin.create-space');
    }

    public function storeSpace(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'edificio' => ['required', 'string', 'max:100'],
            'nome' => ['required', 'string', 'max:100'],
            'tipo' => ['required', Rule::in(['SALA', 'LABORATORIO', 'AUDITORIO', 'ESPACO_ESTUDO'])],
            'capacidade' => ['required', 'integer', 'min:1'],
            'piso' => ['nullable', 'integer'],
            'descricao' => ['nullable', 'string'],
        ]);

        $espaco = DB::transaction(function () use ($dados): Espaco {
            $espaco = Espaco::query()->create([...$dados, 'ativo' => true]);
            $this->registarAuditoria('criar', 'espaco', $espaco->id, [
                'edificio' => $espaco->edificio,
                'nome' => $espaco->nome,
            ]);

            return $espaco;
        });

        return redirect('/admin/espacos')->with('sucesso', 'Espaço criado.');
    }

    public function confirmSpaceDeactivation(Espaco $espaco): View
    {
        return $this->reactPage('admin.deactivate-space', [
            'espaco' => $espaco,
            'reservasAtivas' => Pedido::query()
                ->where('espaco_id', $espaco->id)
                ->whereIn('estado', ['PENDENTE', 'APROVADA'])
                ->where('fim', '>', now())
                ->count(),
        ]);
    }

    public function deactivateSpace(Espaco $espaco): RedirectResponse
    {
        DB::transaction(function () use ($espaco): void {
            $space = Espaco::query()->lockForUpdate()->findOrFail($espaco->id);
            $space->update(['ativo' => false]);
            $this->registarAuditoria('desativar', 'espaco', $space->id, [
                'edificio' => $space->edificio,
                'nome' => $space->nome,
            ]);
        });

        return redirect('/admin/espacos')->with('sucesso', 'Espaço desativado.');
    }

    public function equipment(): View
    {
        return $this->reactPage('admin.equipment', [
            'espacos' => Espaco::query()->where('ativo', true)->orderBy('edificio')->orderBy('nome')->get(['id', 'edificio', 'nome']),
            'equipamentos' => Equipamento::query()
                ->with('espaco:id,edificio,nome')
                ->orderBy('nome')
                ->get(),
        ]);
    }

    public function storeEquipment(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'espaco_id' => ['required', 'integer', 'exists:espacos,id'],
            'nome' => ['required', 'string', 'max:100'],
            'descricao' => ['nullable', 'string'],
            'reservavel' => ['required', 'boolean'],
        ]);
        Espaco::query()->where('ativo', true)->findOrFail($dados['espaco_id']);

        $equipamento = DB::transaction(function () use ($dados): Equipamento {
            $equipamento = Equipamento::query()->create([
                'espaco_id' => $dados['espaco_id'],
                'nome' => $dados['nome'],
                'descricao' => $dados['descricao'] ?? null,
                'reservavel' => (bool) $dados['reservavel'],
                'ativo' => true,
            ]);
            $this->registarAuditoria('criar', 'equipamento', $equipamento->id, [
                'nome' => $equipamento->nome,
                'espaco_id' => $equipamento->espaco_id,
            ]);

            return $equipamento;
        });

        return redirect('/admin/equipamentos')->with('sucesso', 'Equipamento adicionado.');
    }

    public function updateEquipment(Request $request, Equipamento $equipamento): RedirectResponse
    {
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:100'],
            'descricao' => ['nullable', 'string'],
            'reservavel' => ['required', 'boolean'],
            'ativo' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($dados, $equipamento): void {
            $item = Equipamento::query()->findOrFail($equipamento->id);
            $item->update($dados);
            $this->registarAuditoria('atualizar', 'equipamento', $item->id, $dados);
        });

        return redirect('/admin/equipamentos')->with('sucesso', 'Equipamento atualizado.');
    }

    public function users(Request $request): View
    {
        $estado = $request->query('estado', 'TODOS');
        $estadosPermitidos = ['ATIVOS', 'INATIVOS', 'TODOS'];

        if (! in_array($estado, $estadosPermitidos, true)) {
            $estado = 'TODOS';
        }

        $utilizadores = User::query()
            ->when($estado === 'ATIVOS', fn (Builder $query) => $query->where('ativo', true))
            ->when($estado === 'INATIVOS', fn (Builder $query) => $query->where('ativo', false))
            ->orderBy('nome')
            ->get(['id', 'nome', 'email', 'perfil', 'ativo', 'created_at']);

        return $this->reactPage('admin.users', [
            'utilizadores' => $utilizadores,
            'estadoAtual' => $estado,
        ]);
    }

    public function updateUser(Request $request, User $utilizador): RedirectResponse
    {
        $dados = $request->validate([
            'perfil' => ['required', Rule::in(['UTILIZADOR', 'GESTOR_ESPACOS', 'ADMINISTRADOR'])],
            'ativo' => ['required', 'boolean'],
        ]);

        if ($utilizador->is(Auth::user()) && ! $request->boolean('ativo')) {
            return back()->withErrors(['ativo' => 'Não podes desativar a tua própria conta.'])->withInput();
        }

        DB::transaction(function () use ($dados, $utilizador): void {
            $administradoresAtivos = User::query()
                ->where('perfil', 'ADMINISTRADOR')
                ->where('ativo', true)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);
            $user = User::query()->lockForUpdate()->findOrFail($utilizador->id);
            $retiraAcessoAdmin = $user->perfil === 'ADMINISTRADOR'
                && $user->ativo
                && ($dados['perfil'] !== 'ADMINISTRADOR' || ! (bool) $dados['ativo']);

            if ($retiraAcessoAdmin && $administradoresAtivos->count() <= 1) {
                throw ValidationException::withMessages([
                    'perfil' => 'É necessário manter pelo menos um administrador ativo.',
                ]);
            }

            $user->update([
                'perfil' => $dados['perfil'],
                'ativo' => (bool) $dados['ativo'],
            ]);
            $this->registarAuditoria('atualizar', 'utilizador', $user->id, [
                'perfil' => $user->perfil,
                'ativo' => $user->ativo,
            ]);
        });

        return redirect('/admin/utilizadores')->with('sucesso', 'Utilizador atualizado.');
    }

    public function reports(Request $request): View
    {
        $filtros = $request->validate([
            'inicio' => ['nullable', 'date', 'required_with:fim'],
            'fim' => ['nullable', 'date', 'required_with:inicio', 'after_or_equal:inicio'],
        ]);
        $inicio = $filtros['inicio'] ?? now()->startOfMonth()->toDateString();
        $fim = $filtros['fim'] ?? now()->toDateString();
        $reservas = $this->reservasNoPeriodo($inicio, $fim);
        $porEstado = (clone $reservas)
            ->select('estado', DB::raw('COUNT(*) AS total'))
            ->groupBy('estado')
            ->orderBy('estado')
            ->get();
        $porEspaco = (clone $reservas)
            ->join('espacos', 'espacos.id', '=', 'reservas.espaco_id')
            ->select('espacos.edificio', 'espacos.nome', DB::raw('COUNT(reservas.id) AS total'))
            ->groupBy('espacos.edificio', 'espacos.nome')
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        return $this->reactPage('admin.reports', [
            'inicio' => $inicio,
            'fim' => $fim,
            'totalReservas' => (clone $reservas)->count(),
            'porEstado' => $porEstado,
            'porEspaco' => $porEspaco,
        ]);
    }

    public function exportForm(): View
    {
        return $this->reactPage('admin.export');
    }

    public function export(Request $request): StreamedResponse
    {
        $dados = $request->validate([
            'tipo' => ['required', Rule::in(['reservas', 'espacos', 'equipamentos', 'utilizadores'])],
            'inicio' => ['nullable', 'date', 'required_with:fim'],
            'fim' => ['nullable', 'date', 'required_with:inicio', 'after_or_equal:inicio'],
        ]);
        $tipo = $dados['tipo'];
        $inicio = $dados['inicio'] ?? null;
        $fim = $dados['fim'] ?? null;
        $nomeFicheiro = 'istec-'.$tipo.'-'.now()->format('Ymd-His').'.csv';
        $this->registarAuditoria('exportar', $tipo, null, [
            'inicio' => $inicio,
            'fim' => $fim,
        ]);

        return response()->streamDownload(function () use ($tipo, $inicio, $fim): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                throw new \RuntimeException('Não foi possível iniciar a exportação CSV.');
            }

            fwrite($output, "\xEF\xBB\xBF");

            match ($tipo) {
                'reservas' => $this->escreverReservasCsv($output, $inicio, $fim),
                'espacos' => $this->escreverEspacosCsv($output),
                'equipamentos' => $this->escreverEquipamentosCsv($output),
                'utilizadores' => $this->escreverUtilizadoresCsv($output),
            };

            fclose($output);
        }, $nomeFicheiro, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function audit(): View
    {
        return $this->reactPage('admin.audit', [
            'registos' => DB::table('registos_auditoria')
                ->leftJoin('utilizadores', 'utilizadores.id', '=', 'registos_auditoria.utilizador_id')
                ->select(
                    'registos_auditoria.id',
                    'registos_auditoria.acao',
                    'registos_auditoria.entidade',
                    'registos_auditoria.entidade_id',
                    'registos_auditoria.detalhes',
                    'registos_auditoria.ocorrido_em',
                    'utilizadores.nome AS utilizador_nome',
                )
                ->orderByDesc('registos_auditoria.ocorrido_em')
                ->paginate(50),
        ]);
    }

    private function reservasNoPeriodo(string $inicio, string $fim): Builder
    {
        return Pedido::query()
            ->whereDate('inicio', '>=', $inicio)
            ->whereDate('inicio', '<=', $fim);
    }

    /**
     * @param  resource  $output
     */
    private function escreverReservasCsv(mixed $output, ?string $inicio, ?string $fim): void
    {
        fputcsv($output, ['ID', 'Edifício', 'Espaço', 'Utilizador', 'Início', 'Fim', 'Participantes', 'Estado', 'Finalidade'], ';', '"', '');
        Pedido::query()
            ->join('espacos', 'espacos.id', '=', 'reservas.espaco_id')
            ->join('utilizadores', 'utilizadores.id', '=', 'reservas.utilizador_id')
            ->when($inicio !== null, fn (Builder $query) => $query->whereDate('reservas.inicio', '>=', $inicio))
            ->when($fim !== null, fn (Builder $query) => $query->whereDate('reservas.inicio', '<=', $fim))
            ->select(
                'reservas.id',
                'espacos.edificio',
                'espacos.nome AS espaco_nome',
                'utilizadores.nome AS utilizador_nome',
                'reservas.inicio',
                'reservas.fim',
                'reservas.participantes',
                'reservas.estado',
                'reservas.motivo',
            )
            ->orderBy('reservas.inicio')
            ->cursor()
            ->each(fn (Pedido $pedido) => fputcsv($output, $this->csvSafeRow($pedido->getAttributes()), ';', '"', ''));
    }

    /**
     * @param  resource  $output
     */
    private function escreverEspacosCsv(mixed $output): void
    {
        fputcsv($output, ['ID', 'Edifício', 'Nome', 'Tipo', 'Capacidade', 'Piso', 'Ativo'], ';', '"', '');
        Espaco::query()->orderBy('edificio')->orderBy('nome')->cursor()->each(
            fn (Espaco $espaco) => fputcsv($output, $this->csvSafeRow([
                $espaco->id,
                $espaco->edificio,
                $espaco->nome,
                $espaco->tipo,
                $espaco->capacidade,
                $espaco->piso,
                $espaco->ativo ? 'Sim' : 'Não',
            ]), ';', '"', ''),
        );
    }

    /**
     * @param  resource  $output
     */
    private function escreverEquipamentosCsv(mixed $output): void
    {
        fputcsv($output, ['ID', 'Equipamento', 'Espaço', 'Reservável', 'Ativo'], ';', '"', '');
        Equipamento::query()
            ->join('espacos', 'espacos.id', '=', 'equipamentos.espaco_id')
            ->select('equipamentos.*', 'espacos.nome AS espaco_nome')
            ->orderBy('equipamentos.nome')
            ->cursor()
            ->each(
                fn (Equipamento $equipamento) => fputcsv($output, $this->csvSafeRow([
                    $equipamento->id,
                    $equipamento->nome,
                    $equipamento->getAttribute('espaco_nome'),
                    $equipamento->reservavel ? 'Sim' : 'Não',
                    $equipamento->ativo ? 'Sim' : 'Não',
                ]), ';', '"', ''),
            );
    }

    /**
     * @param  resource  $output
     */
    private function escreverUtilizadoresCsv(mixed $output): void
    {
        fputcsv($output, ['ID', 'Nome', 'E-mail', 'Perfil', 'Ativo', 'Criado em'], ';', '"', '');
        User::query()->orderBy('nome')->cursor()->each(
            fn (User $user) => fputcsv($output, $this->csvSafeRow([
                $user->id,
                $user->nome,
                $user->email,
                $user->perfil,
                $user->ativo ? 'Sim' : 'Não',
                $user->created_at?->toDateTimeString(),
            ]), ';', '"', ''),
        );
    }

    /**
     * @param  array<int, mixed>  $row
     * @return array<int, mixed>
     */
    private function csvSafeRow(array $row): array
    {
        return array_map(function (mixed $value): mixed {
            if (! is_string($value)) {
                return $value;
            }

            return preg_match('/^[\s]*[=+\-@]/u', $value) === 1 ? "'".$value : $value;
        }, $row);
    }

    /**
     * @param  array<string, mixed>  $detalhes
     */
    private function registarAuditoria(string $acao, string $entidade, ?int $entidadeId, array $detalhes): void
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
}
