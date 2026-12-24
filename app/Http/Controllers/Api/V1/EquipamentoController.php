<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\EquipamentoResource;
use App\Models\Equipamento;
use App\Models\Espaco;
use App\Models\RegistoAuditoria;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EquipamentoController extends Controller
{
    public function store(Request $request, Espaco $espaco): JsonResponse
    {
        abort_unless($espaco->ativo, 404);

        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:100'],
            'descricao' => ['nullable', 'string'],
            'reservavel' => ['required', 'boolean'],
        ]);

        $equipamento = DB::transaction(function () use ($request, $espaco, $dados): Equipamento {
            $equipamento = $espaco->equipamentos()->create([...$dados, 'ativo' => true]);
            RegistoAuditoria::registar($request->user()->id, 'criar', 'equipamento', $equipamento->id, [
                'nome' => $equipamento->nome,
                'espaco_id' => $espaco->id,
            ]);

            return $equipamento;
        });

        return (new EquipamentoResource($equipamento->refresh()))
            ->response()
            ->setStatusCode(201);
    }

    public function update(Request $request, Equipamento $equipamento): EquipamentoResource
    {
        $dados = $request->validate([
            'nome' => ['sometimes', 'required', 'string', 'max:100'],
            'descricao' => ['sometimes', 'nullable', 'string'],
            'reservavel' => ['sometimes', 'required', 'boolean'],
            'ativo' => ['sometimes', 'required', 'boolean'],
        ]);

        DB::transaction(function () use ($request, $equipamento, $dados): void {
            $equipamento->update($dados);
            RegistoAuditoria::registar($request->user()->id, 'atualizar', 'equipamento', $equipamento->id, $dados);
        });

        return new EquipamentoResource($equipamento->refresh());
    }
}
