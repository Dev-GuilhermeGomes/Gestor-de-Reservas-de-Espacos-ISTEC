<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\GestorController;
use App\Http\Controllers\UserReservationController;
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

Route::get('/utilizador/conta/email/verificar/{user}/{hash}', [AccountController::class, 'confirmarEmail'])
    ->middleware(['signed', 'throttle:5,1'])
    ->name('account.email.verify');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'sair']);
    Route::get('/utilizador/reservas', [UserReservationController::class, 'history'])
        ->name('user.reservations.index');
    Route::get('/utilizador/reservas/{pedido}/editar', [UserReservationController::class, 'edit'])
        ->name('user.reservations.edit');
    Route::put('/utilizador/reservas/{pedido}', [UserReservationController::class, 'update'])
        ->name('user.reservations.update');
    Route::post('/utilizador/reservas/{pedido}/cancelar', [UserReservationController::class, 'cancel'])
        ->name('user.reservations.cancel');
    Route::get('/utilizador/reservar', [UserReservationController::class, 'create'])
        ->name('user.reservations.create');
    Route::post('/utilizador/reservar', [UserReservationController::class, 'store'])
        ->name('user.reservations.store');
    Route::get('/utilizador/conta', [AccountController::class, 'mostrar'])->name('account.show');
    Route::put('/utilizador/conta', [AccountController::class, 'atualizar'])
        ->middleware('throttle:5,1')
        ->name('account.update');
    Route::post('/utilizador/conta/email/reenviar', [AccountController::class, 'reenviarConfirmacaoEmail'])
        ->middleware('throttle:3,1')
        ->name('account.email.resend');
    Route::delete('/utilizador/conta/email', [AccountController::class, 'cancelarAlteracaoEmail'])
        ->name('account.email.cancel');
    Route::put('/utilizador/conta/palavra-passe', [AccountController::class, 'atualizarPalavraPasse'])
        ->name('account.password.update')
        ->middleware('throttle:5,1');
    Route::view('/painel', 'app', ['page' => ['component' => 'dashboard', 'props' => []]]);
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
    Route::middleware('perfil:ADMINISTRADOR')->prefix('admin')->group(function () {
        Route::get('/', [AdminController::class, 'index']);
        Route::get('/espacos', [AdminController::class, 'spaces']);
        Route::get('/espacos/criar', [AdminController::class, 'createSpace']);
        Route::post('/espacos', [AdminController::class, 'storeSpace']);
        Route::get('/espacos/{espaco}/desativar', [AdminController::class, 'confirmSpaceDeactivation']);
        Route::patch('/espacos/{espaco}/desativar', [AdminController::class, 'deactivateSpace']);
        Route::get('/equipamentos', [AdminController::class, 'equipment']);
        Route::post('/equipamentos', [AdminController::class, 'storeEquipment']);
        Route::patch('/equipamentos/{equipamento}', [AdminController::class, 'updateEquipment']);
        Route::get('/utilizadores', [AdminController::class, 'users']);
        Route::patch('/utilizadores/{utilizador}', [AdminController::class, 'updateUser']);
        Route::get('/relatorios', [AdminController::class, 'reports']);
        Route::get('/exportar', [AdminController::class, 'exportForm']);
        Route::get('/exportar/csv', [AdminController::class, 'export']);
        Route::get('/auditoria', [AdminController::class, 'audit']);
    });
});
