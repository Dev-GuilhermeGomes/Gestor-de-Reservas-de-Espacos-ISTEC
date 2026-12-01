<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UtilizadorResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class UtilizadorController extends Controller
{
    private const PERFIS = ['UTILIZADOR', 'GESTOR_ESPACOS', 'ADMINISTRADOR'];

    public function atual(Request $request): UtilizadorResource
    {
        return new UtilizadorResource($request->user());
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $filtros = $request->validate([
            'pesquisa' => ['sometimes', 'nullable', 'string', 'max:100'],
            'perfil' => ['sometimes', Rule::in(self::PERFIS)],
            'ativo' => ['sometimes', Rule::in(['0', '1'])],
        ]);

        $consulta = User::query();
        $pesquisa = trim($filtros['pesquisa'] ?? '');

        if ($pesquisa !== '') {
            $termo = '%'.mb_strtolower($pesquisa).'%';
            $consulta->where(function ($query) use ($termo): void {
                $query->whereRaw('LOWER(nome) LIKE ?', [$termo])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$termo]);
            });
        }

        if (isset($filtros['perfil'])) {
            $consulta->where('perfil', $filtros['perfil']);
        }

        if (isset($filtros['ativo'])) {
            $consulta->where('ativo', $filtros['ativo'] === '1');
        }

        $utilizadores = $consulta
            ->orderBy('nome')
            ->paginate(20)
            ->withQueryString();

        return UtilizadorResource::collection($utilizadores)->additional([
            'resumo' => [
                'total' => User::query()->count(),
                'administradores' => User::query()->where('perfil', 'ADMINISTRADOR')->count(),
                'gestores' => User::query()->where('perfil', 'GESTOR_ESPACOS')->count(),
                'ativos' => User::query()->where('ativo', true)->count(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', 'unique:utilizadores,email'],
            'perfil' => ['required', Rule::in(self::PERFIS)],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        $utilizador = User::query()->create($dados);

        return (new UtilizadorResource($utilizador))
            ->response()
            ->setStatusCode(201);
    }

    public function update(Request $request, User $utilizador): UtilizadorResource|JsonResponse
    {
        $dados = $request->validate([
            'nome' => ['sometimes', 'required', 'string', 'max:150'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('utilizadores', 'email')->ignore($utilizador->getKey())],
            'perfil' => ['sometimes', 'required', Rule::in(self::PERFIS)],
            'ativo' => ['sometimes', 'required', 'boolean'],
            'password' => ['sometimes', 'required', 'string', 'min:12', 'confirmed'],
        ]);

        $novoPerfil = $dados['perfil'] ?? $utilizador->perfil;
        $novoEstado = (bool) ($dados['ativo'] ?? $utilizador->ativo);

        if ($request->user()->is($utilizador) && ($novoPerfil !== 'ADMINISTRADOR' || ! $novoEstado)) {
            return response()->json([
                'message' => 'Não podes retirar o teu próprio acesso de administrador.',
            ], 422);
        }

        $utilizador->fill($dados)->save();

        return new UtilizadorResource($utilizador->refresh());
    }
}
