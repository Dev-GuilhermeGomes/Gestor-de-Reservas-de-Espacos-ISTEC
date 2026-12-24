<?php

use App\Http\Controllers\Api\V1\EquipamentoController;
use App\Http\Controllers\Api\V1\EspacoController;
use App\Http\Controllers\Api\V1\TipoUtilizacaoController;
use App\Http\Controllers\Api\V1\UtilizadorController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('/utilizador', [UtilizadorController::class, 'atual'])->name('utilizador');

    Route::get('/tipos-utilizacao', [TipoUtilizacaoController::class, 'index'])->name('tipos-utilizacao.index');

    Route::get('/espacos', [EspacoController::class, 'index'])->name('espacos.index');
    Route::get('/espacos/{espaco}', [EspacoController::class, 'show'])->name('espacos.show');
    Route::get('/espacos/{espaco}/ocupacao', [EspacoController::class, 'ocupacao'])->name('espacos.ocupacao');

    Route::middleware('perfil:ADMINISTRADOR')->group(function (): void {
        Route::get('/utilizadores', [UtilizadorController::class, 'index'])->name('utilizadores.index');
        Route::post('/utilizadores', [UtilizadorController::class, 'store'])->name('utilizadores.store');
        Route::patch('/utilizadores/{utilizador}', [UtilizadorController::class, 'update'])->name('utilizadores.update');

        Route::post('/espacos', [EspacoController::class, 'store'])->name('espacos.store');
        Route::patch('/espacos/{espaco}', [EspacoController::class, 'update'])->name('espacos.update');
        Route::post('/espacos/{espaco}/equipamentos', [EquipamentoController::class, 'store'])->name('equipamentos.store');
        Route::patch('/equipamentos/{equipamento}', [EquipamentoController::class, 'update'])->name('equipamentos.update');
    });
});
