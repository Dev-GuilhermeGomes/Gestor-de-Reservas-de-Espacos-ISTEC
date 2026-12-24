<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\TipoUtilizacaoResource;
use App\Models\TipoUtilizacao;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TipoUtilizacaoController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return TipoUtilizacaoResource::collection(
            TipoUtilizacao::query()->orderBy('prioridade')->get(),
        );
    }
}
