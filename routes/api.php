<?php

use App\Http\Controllers\Api\V1\UtilizadorController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('v1')->group(function (): void {
    Route::get('/utilizador', [UtilizadorController::class, 'atual'])
        ->name('api.v1.utilizador');

    Route::middleware('perfil:ADMINISTRADOR')->group(function (): void {
        Route::get('/utilizadores', [UtilizadorController::class, 'index'])
            ->name('api.v1.utilizadores.index');
        Route::post('/utilizadores', [UtilizadorController::class, 'store'])
            ->name('api.v1.utilizadores.store');
        Route::patch('/utilizadores/{utilizador}', [UtilizadorController::class, 'update'])
            ->name('api.v1.utilizadores.update');
    });
});
