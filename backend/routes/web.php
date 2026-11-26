<?php

use App\Http\Controllers\Api\AuditoriaController;
use App\Http\Controllers\Api\ConfiguracaoController;
use App\Http\Controllers\Api\DossieController;
use App\Http\Controllers\Api\VolumeController;
use App\Http\Controllers\Api\DocumentoController;
use App\Http\Controllers\Api\SessaoController;
use App\Http\Controllers\AuditoriaPaginaController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ExplorarController;
use App\Http\Controllers\PaginasPublicasController;
use App\Http\Controllers\SenhaController;
use App\Http\Controllers\UsuarioGestaoController;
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

// Recuperação de senha e primeiro acesso (o link vai por e-mail; sem SMTP, fica no log)
Route::get('/esqueci-senha', [SenhaController::class, 'esqueci'])->name('password.request');
Route::post('/esqueci-senha', [SenhaController::class, 'enviarLink'])->middleware('throttle:5,1')->name('password.email');
Route::get('/redefinir-senha/{token}', [SenhaController::class, 'redefinirForm'])->name('password.reset');
Route::post('/redefinir-senha', [SenhaController::class, 'redefinir'])->middleware('throttle:10,1')->name('password.update');

// Aplicação: tudo abaixo exige sessão autenticada
Route::middleware('auth')->group(function () {
    Route::get('/', [ExplorarController::class, 'index'])->name('inicio');
    Route::get('/auditoria', [AuditoriaPaginaController::class, 'index'])->name('auditoria');
    Route::get('/usuarios', [UsuariosPaginaController::class, 'index'])->name('usuarios');
    Route::get('/usuarios/novo', [UsuarioGestaoController::class, 'criar'])->name('usuarios.novo');
    Route::post('/usuarios', [UsuarioGestaoController::class, 'salvar'])->name('usuarios.salvar');
    Route::get('/usuarios/{usuario}/editar', [UsuarioGestaoController::class, 'editar'])->name('usuarios.editar');
    Route::put('/usuarios/{usuario}', [UsuarioGestaoController::class, 'atualizar'])->name('usuarios.atualizar');
    Route::post('/usuarios/{usuario}/link-senha', [UsuarioGestaoController::class, 'reenviarLink'])->name('usuarios.link');

    Route::prefix('api')->group(function () {
        Route::get('/eu', [SessaoController::class, 'eu']);
        Route::get('/documentos', [DocumentoController::class, 'index']);
        Route::get('/documentos/{codigo}', [DocumentoController::class, 'show'])
            ->where('codigo', '[A-Za-z0-9-]{4,20}');
        Route::get('/auditoria', [AuditoriaController::class, 'index']);
        Route::get('/auditoria/integridade', [AuditoriaController::class, 'integridade']);

        // Configuração por órgão (especificação, seção 3) e navegação do acervo conforme o modelo (D1).
        Route::get('/configuracao/organizacao', [ConfiguracaoController::class, 'mostrar']);
        Route::put('/configuracao/organizacao', [ConfiguracaoController::class, 'atualizar'])->middleware('throttle:30,1');
        Route::get('/acervo/navegacao', [ConfiguracaoController::class, 'navegacao']);

        // Dossiês, busca por folha e ações arquivísticas (seções 4, 7, 10 e 11). Permissão no servidor.
        $codigoDossie = '[A-Za-z0-9-]{4,30}';
        Route::get('/dossies', [DossieController::class, 'index'])->middleware('throttle:120,1');
        Route::get('/dossies/{codigo}', [DossieController::class, 'show'])->where('codigo', $codigoDossie)->middleware('throttle:120,1');
        Route::get('/busca/folhas', [DossieController::class, 'buscarFolhas'])->middleware('throttle:60,1');
        Route::middleware('throttle:30,1')->group(function () use ($codigoDossie) {
            Route::post('/dossies/{codigo}/volumes/{numero}/justificativa', [VolumeController::class, 'justificar'])->where(['codigo' => $codigoDossie, 'numero' => '[0-9]{1,4}']);
            Route::post('/dossies/{codigo}/volumes/{numero}/certificar', [VolumeController::class, 'certificar'])->where(['codigo' => $codigoDossie, 'numero' => '[0-9]{1,4}']);
            Route::post('/dossies/{codigo}/volumes/{numero}/metadados', [VolumeController::class, 'corrigirMetadado'])->where(['codigo' => $codigoDossie, 'numero' => '[0-9]{1,4}']);
            Route::post('/dossies/{codigo}/juntadas', [VolumeController::class, 'juntar'])->where('codigo', $codigoDossie);
        });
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
