<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EspacoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'edificio' => $this->edificio,
            'nome' => $this->nome,
            'nome_completo' => $this->nome_completo,
            'tipo' => $this->tipo,
            'capacidade' => $this->capacidade,
            'piso' => $this->piso,
            'descricao' => $this->descricao,
            'ativo' => $this->ativo,
            'equipamentos' => EquipamentoResource::collection($this->whenLoaded('equipamentos')),
        ];
    }
}
