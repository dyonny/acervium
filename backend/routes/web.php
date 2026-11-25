<?php

use App\Http\Controllers\Api\AuditoriaController;
use App\Http\Controllers\Api\DocumentoController;
use App\Http\Controllers\Api\SessaoController;
use App\Http\Controllers\AuditoriaPaginaController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ExplorarController;
use App\Http\Controllers\PaginasPublicasController;
use App\Http\Controllers\UsuariosPaginaController;
use Illuminate\Support\Facades\Route;

// Páginas públicas (sem sessão)
Route::get('/apresentacao', [PaginasPublicasController::class, 'apresentacao'])->name('apresentacao');
Route::get('/privacidade', [PaginasPublicasController::class, 'privacidade'])->name('privacidade');
Route::get('/termos-lai', [PaginasPublicasController::class, 'termosLai'])->name('termos-lai');

// Entrada e saída
Route::get('/entrar', [AuthController::class, 'mostrarEntrar'])->name('entrar');
Route::post('/entrar', [AuthController::class, 'entrar'])->middleware('throttle:login');
Route::post('/sair', [AuthController::class, 'sair'])->middleware('auth')->name('sair');

// Aplicação: tudo abaixo exige sessão autenticada
Route::middleware('auth')->group(function () {
    Route::get('/', [ExplorarController::class, 'index'])->name('inicio');
    Route::get('/auditoria', [AuditoriaPaginaController::class, 'index'])->name('auditoria');
    Route::get('/usuarios', [UsuariosPaginaController::class, 'index'])->name('usuarios');

    Route::prefix('api')->group(function () {
        Route::get('/eu', [SessaoController::class, 'eu']);
        Route::get('/documentos', [DocumentoController::class, 'index']);
        Route::get('/documentos/{codigo}', [DocumentoController::class, 'show'])
            ->where('codigo', '[A-Za-z0-9-]{4,20}');
        Route::get('/auditoria', [AuditoriaController::class, 'index']);
        Route::get('/auditoria/integridade', [AuditoriaController::class, 'integridade']);
    });
});

// Protótipo de design: página estática para revisão visual, sem dados reais
Route::get('/prototipo', [ExplorarController::class, 'prototipo']);
// "/prototipo" sem barra final faz o "assets/..." relativo do HTML resolver para "/assets/...".
// As duas rotas apontam para a mesma lista fechada de arquivos.
Route::get('/prototipo/assets/{arquivo}', [ExplorarController::class, 'prototipoAsset'])
    ->where('arquivo', '[A-Za-z0-9._-]+');
Route::get('/assets/{arquivo}', [ExplorarController::class, 'prototipoAsset'])
    ->where('arquivo', '[A-Za-z0-9._-]+');
