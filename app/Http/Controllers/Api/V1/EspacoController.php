<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\EspacoResource;
use App\Models\Espaco;
use App\Models\Indisponibilidade;
use App\Models\Pedido;
use App\Models\RegistoAuditoria;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class EspacoController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filtros = $request->validate([
            'pesquisa' => ['sometimes', 'nullable', 'string', 'max:100'],
            'tipo' => ['sometimes', Rule::in(Espaco::TIPOS)],
            'capacidade_minima' => ['sometimes', 'integer', 'min:1'],
            'ativo' => ['sometimes', Rule::in(['0', '1'])],
        ]);

        $pesquisa = trim($filtros['pesquisa'] ?? '');
        $podeVerInativos = $request->user()->eAdministrador();

        $espacos = Espaco::query()
            ->when(! $podeVerInativos, fn ($query) => $query->where('ativo', true))
            ->when($podeVerInativos && isset($filtros['ativo']), function ($query) use ($filtros): void {
                $query->where('ativo', $filtros['ativo'] === '1');
            })
            ->when($pesquisa !== '', function ($query) use ($pesquisa): void {
                $termo = '%'.mb_strtolower($pesquisa).'%';
                $query->where(function ($query) use ($termo): void {
                    $query->whereRaw('LOWER(nome) LIKE ?', [$termo])
                        ->orWhereRaw('LOWER(edificio) LIKE ?', [$termo]);
                });
            })
            ->when(isset($filtros['tipo']), fn ($query) => $query->where('tipo', $filtros['tipo']))
            ->when(isset($filtros['capacidade_minima']), function ($query) use ($filtros): void {
                $query->where('capacidade', '>=', $filtros['capacidade_minima']);
            })
            ->orderBy('edificio')
            ->orderBy('nome')
            ->paginate(20)
            ->withQueryString();

        return EspacoResource::collection($espacos);
    }

    public function show(Request $request, Espaco $espaco): EspacoResource
    {
        abort_unless($espaco->ativo || $request->user()->eAdministrador(), 404);

        return new EspacoResource($espaco->load(['equipamentos' => function ($query): void {
            $query->where('ativo', true)->orderBy('nome');
        }]));
    }

    /**
     * Horários ocupados num dia, sem expor quem fez cada reserva.
     */
    public function ocupacao(Request $request, Espaco $espaco): JsonResponse
    {
        abort_unless($espaco->ativo || $request->user()->eAdministrador(), 404);

        $dados = $request->validate([
            'data' => ['sometimes', 'date_format:Y-m-d'],
        ]);
        $inicioDia = CarbonImmutable::parse($dados['data'] ?? now()->toDateString())->startOfDay();
        $fimDia = $inicioDia->endOfDay();

        $reservas = Pedido::query()
            ->where('espaco_id', $espaco->id)
            ->whereIn('estado', Pedido::ESTADOS_ATIVOS)
            ->where('inicio', '<', $fimDia)
            ->where('fim', '>', $inicioDia)
            ->orderBy('inicio')
            ->get(['inicio', 'fim', 'estado']);

        $indisponibilidades = Indisponibilidade::query()
            ->where('espaco_id', $espaco->id)
            ->aBloquear($inicioDia, $fimDia)
            ->orderBy('inicio')
            ->get(['inicio', 'fim', 'motivo']);

        return response()->json([
            'data' => [
                'espaco_id' => $espaco->id,
                'data' => $inicioDia->toDateString(),
                'reservas' => $reservas->map(fn (Pedido $reserva): array => [
                    'inicio' => $reserva->inicio->toISOString(),
                    'fim' => $reserva->fim->toISOString(),
                    'estado' => $reserva->estado,
                ]),
                'indisponibilidades' => $indisponibilidades->map(fn (Indisponibilidade $registo): array => [
                    'inicio' => $registo->inicio->toISOString(),
                    'fim' => $registo->fim->toISOString(),
                    'motivo' => $registo->motivo,
                ]),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'edificio' => ['required', 'string', 'max:100'],
            'nome' => ['required', 'string', 'max:100'],
            'tipo' => ['required', Rule::in(Espaco::TIPOS)],
            'capacidade' => ['required', 'integer', 'min:1'],
            'piso' => ['nullable', 'integer'],
            'descricao' => ['nullable', 'string'],
        ]);

        $espaco = DB::transaction(function () use ($request, $dados): Espaco {
            $espaco = Espaco::query()->create([...$dados, 'ativo' => true]);
            RegistoAuditoria::registar($request->user()->id, 'criar', 'espaco', $espaco->id, [
                'edificio' => $espaco->edificio,
                'nome' => $espaco->nome,
            ]);

            return $espaco;
        });

        return (new EspacoResource($espaco->refresh()))
            ->response()
            ->setStatusCode(201);
    }

    public function update(Request $request, Espaco $espaco): EspacoResource
    {
        $dados = $request->validate([
            'edificio' => ['sometimes', 'required', 'string', 'max:100'],
            'nome' => ['sometimes', 'required', 'string', 'max:100'],
            'tipo' => ['sometimes', 'required', Rule::in(Espaco::TIPOS)],
            'capacidade' => ['sometimes', 'required', 'integer', 'min:1'],
            'piso' => ['sometimes', 'nullable', 'integer'],
            'descricao' => ['sometimes', 'nullable', 'string'],
            'ativo' => ['sometimes', 'required', 'boolean'],
        ]);

        DB::transaction(function () use ($request, $espaco, $dados): void {
            $foiDesativado = $espaco->ativo && array_key_exists('ativo', $dados) && ! $dados['ativo'];

            $espaco->update($dados);
            RegistoAuditoria::registar(
                $request->user()->id,
                $foiDesativado ? 'desativar' : 'atualizar',
                'espaco',
                $espaco->id,
                $dados,
            );
        });

        return new EspacoResource($espaco->refresh());
    }
}
