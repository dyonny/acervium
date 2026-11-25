<?php

use App\Http\Controllers\Api\DocumentoController;
use App\Http\Controllers\Api\SessaoController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ExplorarController;
use Illuminate\Support\Facades\Route;

// Entrada e saída
Route::get('/entrar', [AuthController::class, 'mostrarEntrar'])->name('entrar');
Route::post('/entrar', [AuthController::class, 'entrar'])->middleware('throttle:login');
Route::post('/sair', [AuthController::class, 'sair'])->middleware('auth')->name('sair');

// Aplicação: tudo abaixo exige sessão autenticada
Route::middleware('auth')->group(function () {
    Route::get('/', [ExplorarController::class, 'index'])->name('inicio');

    Route::prefix('api')->group(function () {
        Route::get('/eu', [SessaoController::class, 'eu']);
        Route::get('/documentos', [DocumentoController::class, 'index']);
        Route::get('/documentos/{codigo}', [DocumentoController::class, 'show'])
            ->where('codigo', '[A-Za-z0-9-]{4,20}');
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
