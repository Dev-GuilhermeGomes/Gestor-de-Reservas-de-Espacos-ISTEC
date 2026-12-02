<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\GestorController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect(auth()->check() ? '/painel' : '/login'));

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'mostrar'])->name('login');
    Route::post('/login', [AuthController::class, 'entrar'])->middleware('throttle:5,1');
}); // o throttle limita o número de tentativas de login para 5 por minuto, ajudando a prevenir ataques de força bruta.

Route::middleware('throttle:5,1')->group(function () {
    Route::get('/two-factor/challenge', [AuthController::class, 'mostrarDesafio']);
    Route::post('/two-factor/challenge', [AuthController::class, 'verificar']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'sair']);
    Route::view('/painel', 'app', ['page' => ['component' => 'dashboard', 'props' => []]]);
    Route::view('/utilizador/reservar', 'app', ['page' => ['component' => 'user.reservation', 'props' => []]]);
    Route::get('/utilizador/seguranca', [AuthController::class, 'seguranca']);
    Route::get('/two-factor/setup', [AuthController::class, 'mostrarConfiguracao'])->middleware('throttle:5,1');
    Route::post('/two-factor/setup', [AuthController::class, 'configurar'])->middleware('throttle:5,1');
    Route::post('/two-factor/disable', [AuthController::class, 'desativar'])->middleware('throttle:5,1');
    Route::get('/gestor', [GestorController::class, 'pedidos'])
        ->middleware('perfil:GESTOR_ESPACOS,ADMINISTRADOR');
    Route::get('/gestor/ocupacao', [GestorController::class, 'ocupacao'])
        ->middleware('perfil:GESTOR_ESPACOS,ADMINISTRADOR');
    Route::get('/gestor/indisponibilidades', [GestorController::class, 'indisponibilidades'])
        ->middleware('perfil:GESTOR_ESPACOS,ADMINISTRADOR');
    Route::get('/gestor/indisponibilidades/criar', [GestorController::class, 'criarIndisponibilidade'])
        ->middleware('perfil:GESTOR_ESPACOS,ADMINISTRADOR');
    Route::post('/gestor/indisponibilidades', [GestorController::class, 'guardarIndisponibilidade'])
        ->middleware('perfil:GESTOR_ESPACOS,ADMINISTRADOR');
    Route::delete('/gestor/indisponibilidades/{indisponibilidade}', [GestorController::class, 'apagarIndisponibilidade'])
        ->middleware('perfil:GESTOR_ESPACOS,ADMINISTRADOR');
    Route::get('/gestor/indisponibilidades/{indisponibilidade}/editar', [GestorController::class, 'editarIndisponibilidade'])
        ->middleware('perfil:GESTOR_ESPACOS,ADMINISTRADOR');
    Route::put('/gestor/indisponibilidades/{indisponibilidade}', [GestorController::class, 'atualizarIndisponibilidade'])
        ->middleware('perfil:GESTOR_ESPACOS,ADMINISTRADOR');
    Route::get('/gestor/pedidos/{pedido}/recusar', [GestorController::class, 'mostrarRecusa'])
        ->middleware('perfil:GESTOR_ESPACOS,ADMINISTRADOR');
    Route::post('/gestor/pedidos/{pedido}/recusar', [GestorController::class, 'recusar'])
        ->middleware('perfil:GESTOR_ESPACOS,ADMINISTRADOR');
    Route::get('/gestor/pedidos/{pedido}/motivo', [GestorController::class, 'mostrarMotivo'])
        ->middleware('perfil:GESTOR_ESPACOS,ADMINISTRADOR');
    Route::get('/gestor/pedidos/{pedido}/editar', [GestorController::class, 'editarPedido'])
        ->middleware('perfil:GESTOR_ESPACOS,ADMINISTRADOR');
    Route::put('/gestor/pedidos/{pedido}', [GestorController::class, 'atualizarPedido'])
        ->middleware('perfil:GESTOR_ESPACOS,ADMINISTRADOR');
    Route::get('/gestor/salas', [GestorController::class, 'salas'])
        ->middleware('perfil:GESTOR_ESPACOS,ADMINISTRADOR');
    Route::get('/gestor/salas/criar', [GestorController::class, 'criarSalaForm'])
        ->middleware('perfil:GESTOR_ESPACOS,ADMINISTRADOR');
    Route::post('/gestor/salas', [GestorController::class, 'criarSala'])
        ->middleware('perfil:GESTOR_ESPACOS,ADMINISTRADOR');
    Route::get('/gestor/salas/{espaco}/editar', [GestorController::class, 'editarSala'])
        ->middleware('perfil:GESTOR_ESPACOS,ADMINISTRADOR');
    Route::put('/gestor/salas/{espaco}', [GestorController::class, 'atualizarSala'])
        ->middleware('perfil:GESTOR_ESPACOS,ADMINISTRADOR');
    Route::post('/gestor/salas/{espaco}/equipamentos', [GestorController::class, 'adicionarEquipamento'])
        ->middleware('perfil:GESTOR_ESPACOS,ADMINISTRADOR');
    Route::prefix('admin')
        ->name('admin.')
        ->middleware('perfil:ADMINISTRADOR')
        ->group(function (): void {
            Route::get('/', [AdminController::class, 'espacos'])->name('spaces.index');
            Route::get('/espacos', [AdminController::class, 'espacos'])->name('spaces.list');
            Route::post('/espacos', [AdminController::class, 'guardarEspaco'])->name('spaces.store');
            Route::put('/espacos/{espaco}', [AdminController::class, 'atualizarEspaco'])->name('spaces.update');
            Route::post('/espacos/{espaco}/desativar', [AdminController::class, 'desativarEspaco'])->name('spaces.deactivate');
            Route::post('/espacos/{espaco}/ativar', [AdminController::class, 'ativarEspaco'])->name('spaces.activate');
            Route::get('/espacos/{espaco}/historico', [AdminController::class, 'historicoEspaco'])->name('spaces.history');

            Route::get('/equipamentos', [AdminController::class, 'equipamentos'])->name('equipment.index');
            Route::post('/equipamentos', [AdminController::class, 'guardarEquipamento'])->name('equipment.store');
            Route::put('/equipamentos/{equipamento}', [AdminController::class, 'atualizarEquipamento'])->name('equipment.update');

            Route::get('/utilizadores', [AdminController::class, 'utilizadores'])->name('users.index');
            Route::post('/utilizadores', [AdminController::class, 'guardarUtilizador'])->name('users.store');
            Route::put('/utilizadores/{utilizador}', [AdminController::class, 'atualizarUtilizador'])->name('users.update');

            Route::get('/ocupacao', [AdminController::class, 'ocupacao'])->name('occupancy');
            Route::get('/relatorios', [AdminController::class, 'relatorios'])->name('reports');
            Route::get('/exportacao', [AdminController::class, 'exportacao'])->name('exports');
            Route::get('/exportar/{tipo}', [AdminController::class, 'exportar'])->name('export.download');
            Route::get('/auditoria', [AdminController::class, 'auditoria'])->name('audit');
        });
});

Route::fallback(fn () => response()->view('errors.404', status: 404));
