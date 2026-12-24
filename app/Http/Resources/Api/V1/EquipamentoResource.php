<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EquipamentoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'espaco_id' => $this->espaco_id,
            'nome' => $this->nome,
            'descricao' => $this->descricao,
            'reservavel' => $this->reservavel,
            'ativo' => $this->ativo,
        ];
    }
}
