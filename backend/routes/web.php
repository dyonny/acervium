<?php

use App\Http\Controllers\Api\AssistenteController;
use App\Http\Controllers\Api\AuditoriaController;
use App\Http\Controllers\Api\CustodiaController;
use App\Http\Controllers\Api\EstacaoController;
use App\Http\Controllers\Api\GestaoController;
use App\Http\Controllers\Api\LaiController;
use App\Http\Controllers\Api\ConfiguracaoController;
use App\Http\Controllers\Api\DossieController;
use App\Http\Controllers\Api\VolumeController;
use App\Http\Controllers\Api\DocumentoController;
use App\Http\Controllers\Api\SessaoController;
use App\Http\Controllers\AuditoriaPaginaController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ExplorarController;
use App\Http\Controllers\PaginasPublicasController;
use App\Http\Controllers\PlataformaController;
use App\Http\Controllers\PortalLaiController;
use App\Http\Controllers\SenhaController;
use App\Http\Controllers\UsuarioGestaoController;
use App\Http\Controllers\UsuariosPaginaController;
use Illuminate\Support\Facades\Route;

// Páginas públicas (sem sessão)
Route::get('/apresentacao', [PaginasPublicasController::class, 'apresentacao'])->name('apresentacao');
Route::get('/privacidade', [PaginasPublicasController::class, 'privacidade'])->name('privacidade');
Route::get('/termos-lai', [PaginasPublicasController::class, 'termosLai'])->name('termos-lai');
// Formulário de proposta do site público. O limite de 5 por hora por IP fica no controller (só conta envio válido).
// Limites (throttle): o 3º parâmetro dá a cada rota a sua própria contagem. Sem ele, todas as rotas contavam
// juntas por IP (visitante) ou por usuário: o código do autenticador gastava a cota do "esqueci a senha", e
// navegar pelos processos gastava a das ações (429 sem motivo). Teste: SegurancaProducaoTest.
Route::post('/proposta', [\App\Http\Controllers\PropostaController::class, 'enviar'])->middleware('throttle:30,1,proposta')->name('proposta.enviar');

// Conferência pública de uma assinatura por toque (o QR da folha de assinaturas aponta para cá). Não mostra o conteúdo.
Route::get('/verificar/assinatura/{codigo}', [\App\Http\Controllers\VerificarAssinaturaController::class, 'mostrar'])->where('codigo', '[A-Za-z0-9]{40}')->middleware('throttle:30,1,verificar-assinatura')->name('assinatura.verificar');

// Portal LAI (seção 13, item 10): só versões tarjadas, revisadas e publicadas por um servidor.
Route::middleware('throttle:60,1,transparencia')->group(function () {
    Route::get('/transparencia', [PortalLaiController::class, 'index'])->name('transparencia');
    Route::get('/transparencia/{id}', [PortalLaiController::class, 'mostrar'])->whereNumber('id')->name('transparencia.mostrar');
});

// Estação de escaneamento sem internet (seção 13, item 12): autenticada pela assinatura HMAC do envio, sem sessão.
Route::post('/api/estacao/recebimentos', [EstacaoController::class, 'receber'])->middleware('throttle:120,1,estacao-receber');

// Entrada e saída
Route::get('/entrar', [AuthController::class, 'mostrarEntrar'])->name('entrar');
Route::post('/entrar', [AuthController::class, 'entrar'])->middleware('throttle:login');
// Segundo fator da equipe da plataforma (código do aplicativo autenticador).
Route::get('/entrar/codigo', [AuthController::class, 'mostrarCodigo'])->name('entrar.codigo');
Route::post('/entrar/codigo', [AuthController::class, 'confirmarCodigo'])->middleware('throttle:30,1,entrar-codigo');

// Painel da plataforma: só a equipe que opera o Acervium, com segundo fator. Nunca mostra conteúdo de documento.
Route::middleware(['auth', 'plataforma'])->prefix('plataforma')->group(function () {
    Route::get('/', [PlataformaController::class, 'painel'])->name('plataforma');
    Route::get('/clientes/novo', [PlataformaController::class, 'novo'])->name('plataforma.novo');
    // Pedidos de proposta do site público (formulário da landing).
    Route::get('/propostas', [PlataformaController::class, 'propostas'])->name('plataforma.propostas');
    Route::post('/clientes', [PlataformaController::class, 'salvarCliente'])->name('plataforma.clientes.salvar');
    Route::get('/clientes/{orgao}', [PlataformaController::class, 'cliente'])->whereNumber('orgao')->name('plataforma.cliente');
    Route::middleware('throttle:60,1,plataforma-clientes')->whereNumber('orgao')->group(function () {
        Route::post('/clientes/{orgao}/cadastro', [PlataformaController::class, 'atualizarCadastro'])->name('plataforma.cliente.cadastro');
        Route::post('/clientes/{orgao}/contrato', [PlataformaController::class, 'salvarContrato'])->name('plataforma.cliente.contrato');
        Route::post('/clientes/{orgao}/aditivo', [PlataformaController::class, 'aditivo'])->name('plataforma.cliente.aditivo');
        Route::post('/clientes/{orgao}/modulos', [PlataformaController::class, 'modulos'])->name('plataforma.cliente.modulos');
        Route::post('/clientes/{orgao}/contatos', [PlataformaController::class, 'contato'])->name('plataforma.cliente.contato');
        Route::post('/clientes/{orgao}/etapas/{etapa}', [PlataformaController::class, 'etapa'])->whereNumber('etapa')->name('plataforma.cliente.etapa');
        Route::post('/clientes/{orgao}/documentos', [PlataformaController::class, 'documento'])->name('plataforma.cliente.documento');
        Route::post('/clientes/{orgao}/locais', [PlataformaController::class, 'local'])->name('plataforma.cliente.local');
        Route::post('/clientes/{orgao}/medicao', [PlataformaController::class, 'medir'])->name('plataforma.cliente.medir');
        Route::post('/clientes/{orgao}/integridade', [PlataformaController::class, 'integridade'])->middleware('throttle:3,10,plataforma-integridade')->name('plataforma.cliente.integridade');
        // Acesso da equipe ao sistema do cliente, como administrador dele (App\Support\AcessoSuporte).
        Route::post('/clientes/{orgao}/acessar', [PlataformaController::class, 'acessarCliente'])->name('plataforma.cliente.acessar');
        Route::post('/acesso-cliente/sair', [PlataformaController::class, 'sairDoCliente'])->name('plataforma.acesso.sair');
        Route::post('/clientes/{orgao}/devolucao', [PlataformaController::class, 'devolucao'])->name('plataforma.cliente.devolucao');
    });
});
Route::post('/sair', [AuthController::class, 'sair'])->middleware('auth')->name('sair');

// Recuperação de senha e primeiro acesso (o link vai por e-mail; sem SMTP, fica no log)
Route::get('/esqueci-senha', [SenhaController::class, 'esqueci'])->name('password.request');
Route::post('/esqueci-senha', [SenhaController::class, 'enviarLink'])->middleware('throttle:5,1,esqueci-senha')->name('password.email');
Route::get('/redefinir-senha/{token}', [SenhaController::class, 'redefinirForm'])->name('password.reset');
Route::post('/redefinir-senha', [SenhaController::class, 'redefinir'])->middleware('throttle:10,1,redefinir-senha')->name('password.update');

// Aplicação: tudo abaixo exige sessão autenticada
// Página inicial: visitante vê o site público (landing); servidor conectado vê o Acervo.
// Início da área logada: Acervo › Documentos (explorador dos volumes); a aba Processos lista os dossiês.
Route::get('/', [\App\Http\Controllers\AcervoController::class, 'explorar'])->middleware(['site.visitante', 'auth', 'orgao', 'segundo.fator'])->name('inicio');

Route::middleware(['auth', 'orgao', 'segundo.fator'])->group(function () {
    // Segurança da conta: segundo fator (aplicativo autenticador) e códigos de recuperação.
    Route::get('/conta/seguranca', [\App\Http\Controllers\ContaSegurancaController::class, 'mostrar'])->name('conta.seguranca');
    Route::get('/conta/seguranca/ativar', [\App\Http\Controllers\ContaSegurancaController::class, 'ativar'])->name('conta.seguranca.ativar');
    Route::middleware('throttle:10,1,conta-seguranca')->group(function () {
        Route::post('/conta/seguranca/ativar', [\App\Http\Controllers\ContaSegurancaController::class, 'confirmar'])->name('conta.seguranca.confirmar');
        Route::post('/conta/seguranca/codigos', [\App\Http\Controllers\ContaSegurancaController::class, 'novosCodigos'])->name('conta.seguranca.novos_codigos');
        Route::post('/conta/seguranca/desativar', [\App\Http\Controllers\ContaSegurancaController::class, 'desativar'])->name('conta.seguranca.desativar');
    });
    Route::get('/conta/seguranca/codigos', [\App\Http\Controllers\ContaSegurancaController::class, 'codigos'])->name('conta.seguranca.codigos');

    Route::get('/auditoria', [AuditoriaPaginaController::class, 'index'])->name('auditoria');
    Route::get('/usuarios', [UsuariosPaginaController::class, 'index'])->name('usuarios');

    // Estrutura do acervo (fundos e plano de classificação) e envio de documentos pelo navegador.
    Route::get('/acervo/estrutura', [\App\Http\Controllers\EstruturaController::class, 'index'])->name('estrutura');
    // Painel do arquivo: números reais do acervo que o perfil pode abrir.
    Route::get('/painel', [\App\Http\Controllers\PainelController::class, 'mostrar'])->name('painel');
    Route::get('/acervo/processos', [\App\Http\Controllers\AcervoController::class, 'processos'])->name('acervo.processos');
    Route::redirect('/acervo/documentos', '/')->name('acervo.documentos');
    Route::get('/acervo/busca', [\App\Http\Controllers\AcervoController::class, 'buscar'])->middleware('throttle:60,1,busca-folhas-tela')->name('acervo.busca');
    // Leitor do processo: estrutura, visor folha a folha com o PDF, texto do OCR e metadados (mesma regra da API).
    Route::middleware('throttle:240,1,leitor')->group(function () {
        Route::get('/acervo/processos/{codigo}', [\App\Http\Controllers\LeitorController::class, 'mostrar'])->where('codigo', '[A-Za-z0-9-]{4,30}')->name('leitor');
        Route::get('/acervo/processos/{codigo}/volumes/{numero}/pdf', [\App\Http\Controllers\LeitorController::class, 'pdf'])->where(['codigo' => '[A-Za-z0-9-]{4,30}', 'numero' => '[0-9]{1,4}'])->name('leitor.pdf');
        Route::get('/acervo/processos/{codigo}/volumes/{numero}/paginas/{ordem}', [\App\Http\Controllers\LeitorController::class, 'texto'])->where(['codigo' => '[A-Za-z0-9-]{4,30}', 'numero' => '[0-9]{1,4}', 'ordem' => '[0-9]{1,5}'])->name('leitor.texto');
    });
    // Assinatura por toque: desenhar e confirmar com a senha; baixar a versão assinada (PDF do volume + folha de assinaturas).
    Route::post('/acervo/processos/{codigo}/volumes/{numero}/assinar', [\App\Http\Controllers\LeitorController::class, 'assinar'])->where(['codigo' => '[A-Za-z0-9-]{4,30}', 'numero' => '[0-9]{1,4}'])->middleware('throttle:10,1,assinar')->name('leitor.assinar');
    Route::post('/acervo/processos/{codigo}/volumes/{numero}/assinaturas/{assinatura}/cancelar', [\App\Http\Controllers\LeitorController::class, 'cancelarAssinatura'])->where(['codigo' => '[A-Za-z0-9-]{4,30}', 'numero' => '[0-9]{1,4}', 'assinatura' => '[0-9]{1,10}'])->middleware('throttle:10,1,cancelar-assinatura')->name('leitor.assinatura.cancelar');
    Route::get('/acervo/processos/{codigo}/volumes/{numero}/assinado', [\App\Http\Controllers\LeitorController::class, 'pdfAssinado'])->where(['codigo' => '[A-Za-z0-9-]{4,30}', 'numero' => '[0-9]{1,4}'])->middleware('throttle:60,1,pdf-assinado')->name('leitor.assinado');
    Route::get('/enviar', [\App\Http\Controllers\CapturaController::class, 'index'])->name('captura');
    // Digitalização: escanear primeiro, conferir depois (fila de captura com OCR e campos sugeridos).
    Route::get('/digitalizacao', [\App\Http\Controllers\DigitalizacaoController::class, 'index'])->name('digitalizacao');
    Route::get('/digitalizacao/conferencia/{captura?}', [\App\Http\Controllers\DigitalizacaoController::class, 'conferencia'])->whereNumber('captura')->name('digitalizacao.conferencia');
    Route::get('/digitalizacao/{captura}/pdf', [\App\Http\Controllers\DigitalizacaoController::class, 'pdf'])->whereNumber('captura')->name('digitalizacao.pdf');
    Route::middleware('throttle:60,1,estrutura')->group(function () {
        Route::post('/acervo/estrutura/fundos', [\App\Http\Controllers\EstruturaController::class, 'salvarFundo'])->name('estrutura.fundo.salvar');
        Route::put('/acervo/estrutura/fundos/{fundo}', [\App\Http\Controllers\EstruturaController::class, 'atualizarFundo'])->whereNumber('fundo')->name('estrutura.fundo.atualizar');
        Route::post('/acervo/estrutura/classes', [\App\Http\Controllers\EstruturaController::class, 'salvarClasse'])->name('estrutura.classe.salvar');
        Route::put('/acervo/estrutura/classes/{classe}', [\App\Http\Controllers\EstruturaController::class, 'atualizarClasse'])->whereNumber('classe')->name('estrutura.classe.atualizar');
        Route::post('/acervo/estrutura/classes/importar', [\App\Http\Controllers\EstruturaController::class, 'importarClasses'])->name('estrutura.classes.importar');
    });
    Route::middleware('throttle:120,1,captura')->group(function () {
        Route::post('/enviar/dossie', [\App\Http\Controllers\CapturaController::class, 'novoDossie'])->name('captura.dossie');
        Route::post('/enviar/volume', [\App\Http\Controllers\CapturaController::class, 'novoVolume'])->name('captura.volume');
        Route::post('/enviar/volumes/{volume}/justificativa', [\App\Http\Controllers\CapturaController::class, 'justificar'])->whereNumber('volume')->name('captura.justificar');
        Route::post('/enviar/volumes/{volume}/certificar', [\App\Http\Controllers\CapturaController::class, 'certificar'])->whereNumber('volume')->name('captura.certificar');
        Route::post('/enviar/volumes/{volume}/sem-certificacao', [\App\Http\Controllers\CapturaController::class, 'semCertificacao'])->whereNumber('volume')->name('captura.sem_certificacao');
        Route::post('/digitalizacao', [\App\Http\Controllers\DigitalizacaoController::class, 'enviar'])->name('digitalizacao.enviar');
        Route::post('/digitalizacao/{captura}/conferir', [\App\Http\Controllers\DigitalizacaoController::class, 'conferir'])->whereNumber('captura')->name('digitalizacao.conferir');
        Route::post('/digitalizacao/{captura}/ocr', [\App\Http\Controllers\DigitalizacaoController::class, 'ocr'])->whereNumber('captura')->name('digitalizacao.ocr');
        Route::post('/digitalizacao/{captura}/descartar', [\App\Http\Controllers\DigitalizacaoController::class, 'descartar'])->whereNumber('captura')->name('digitalizacao.descartar');
    });
    Route::get('/usuarios/novo', [UsuarioGestaoController::class, 'criar'])->name('usuarios.novo');
    Route::post('/usuarios', [UsuarioGestaoController::class, 'salvar'])->name('usuarios.salvar');
    Route::get('/usuarios/{usuario}/editar', [UsuarioGestaoController::class, 'editar'])->name('usuarios.editar');
    Route::put('/usuarios/{usuario}', [UsuarioGestaoController::class, 'atualizar'])->name('usuarios.atualizar');
    Route::post('/usuarios/{usuario}/link-senha', [UsuarioGestaoController::class, 'reenviarLink'])->name('usuarios.link');
    Route::post('/usuarios/{usuario}/segundo-fator', [UsuarioGestaoController::class, 'redefinirSegundoFator'])->name('usuarios.segundo_fator');
    // Aplicativo de campo: leitura do QR da caixa pelo celular (seção 13, item 13).
    Route::view('/campo', 'campo')->name('campo')->middleware('modulo:campo');
    // Telas das seções 12 e 13: os dados vêm da API, com a mesma regra de acesso no servidor.
    Route::get('/gestao', [\App\Http\Controllers\GestaoPaginaController::class, 'gestao'])->name('gestao');
    Route::get('/lai', [\App\Http\Controllers\GestaoPaginaController::class, 'lai'])->name('lai')->middleware('modulo:portal_lai');
    Route::get('/meu-contrato', [\App\Http\Controllers\GestaoPaginaController::class, 'meuContrato'])->name('meu-contrato');

    Route::prefix('api')->group(function () {
        Route::get('/eu', [SessaoController::class, 'eu']);
        Route::get('/documentos', [DocumentoController::class, 'index']);
        Route::get('/documentos/{codigo}', [DocumentoController::class, 'show'])
            ->where('codigo', '[A-Za-z0-9-]{4,20}');
        Route::get('/auditoria', [AuditoriaController::class, 'index']);
        Route::get('/auditoria/integridade', [AuditoriaController::class, 'integridade'])->middleware('throttle:6,1,auditoria-integridade');

        // Configuração por órgão (especificação, seção 3) e navegação do acervo conforme o modelo (D1).
        Route::get('/configuracao/organizacao', [ConfiguracaoController::class, 'mostrar']);
        Route::put('/configuracao/organizacao', [ConfiguracaoController::class, 'atualizar'])->middleware('throttle:30,1,configuracao');
        Route::get('/acervo/navegacao', [ConfiguracaoController::class, 'navegacao']);

        // Dossiês, busca por folha e ações arquivísticas (seções 4, 7, 10 e 11). Permissão no servidor.
        $codigoDossie = '[A-Za-z0-9-]{4,30}';
        Route::get('/dossies', [DossieController::class, 'index'])->middleware('throttle:120,1,dossies');
        Route::get('/dossies/{codigo}', [DossieController::class, 'show'])->where('codigo', $codigoDossie)->middleware('throttle:120,1,dossie');
        Route::get('/busca/folhas', [DossieController::class, 'buscarFolhas'])->middleware('throttle:60,1,busca-folhas');
        Route::middleware('throttle:30,1,acoes-volume')->group(function () use ($codigoDossie) {
            Route::post('/dossies/{codigo}/volumes/{numero}/justificativa', [VolumeController::class, 'justificar'])->where(['codigo' => $codigoDossie, 'numero' => '[0-9]{1,4}']);
            Route::post('/dossies/{codigo}/volumes/{numero}/certificar', [VolumeController::class, 'certificar'])->where(['codigo' => $codigoDossie, 'numero' => '[0-9]{1,4}']);
            Route::post('/dossies/{codigo}/volumes/{numero}/metadados', [VolumeController::class, 'corrigirMetadado'])->where(['codigo' => $codigoDossie, 'numero' => '[0-9]{1,4}']);
            Route::post('/dossies/{codigo}/juntadas', [VolumeController::class, 'juntar'])->where('codigo', $codigoDossie);
        });

        // Seções 12 e 13: captura, custódia, LAI, gestão do contrato e assistente.
        $volume = ['codigo' => $codigoDossie, 'numero' => '[0-9]{1,4}'];
        $protocolo = '[A-Za-z0-9\/.-]{1,30}';
        Route::get('/dossies/{codigo}/original', [CustodiaController::class, 'original'])->where('codigo', $codigoDossie)->middleware('throttle:120,1,original');
        Route::get('/relacoes', [CustodiaController::class, 'porRelacao'])->middleware('throttle:60,1,relacoes');
        Route::get('/caixas/qr', [CustodiaController::class, 'caixaPorQr'])->middleware('throttle:60,1,caixas-qr')->middleware('modulo:campo');
        Route::get('/gestao/alertas', [GestaoController::class, 'alertas']);
        Route::get('/gestao/produtividade', [GestaoController::class, 'produtividade']);
        Route::get('/gestao/medicao', [GestaoController::class, 'medicao']);
        Route::get('/gestao/duplicatas', [GestaoController::class, 'duplicatas'])->middleware('throttle:10,1,duplicatas');
        Route::get('/gestao/exportacoes', [GestaoController::class, 'exportacoes'])->middleware('modulo:exportacao');
        Route::get('/lai/pedidos', [LaiController::class, 'index'])->middleware('modulo:portal_lai');
        Route::get('/assistente/propostas', [AssistenteController::class, 'index']);
        Route::get('/estacao/recebimentos', [EstacaoController::class, 'pendentes'])->middleware('modulo:estacao');
        Route::middleware('throttle:30,1,acoes-gestao')->group(function () use ($codigoDossie, $volume, $protocolo) {
            Route::post('/dossies/{codigo}/volumes/{numero}/controle-imagem', [GestaoController::class, 'controleImagem'])->where($volume);
            Route::post('/dossies/{codigo}/volumes/{numero}/tarja', [LaiController::class, 'gerarTarja'])->where($volume)->middleware('modulo:portal_lai');
            Route::post('/dossies/{codigo}/emprestimos', [CustodiaController::class, 'emprestar'])->where('codigo', $codigoDossie);
            Route::post('/dossies/{codigo}/devolucao', [CustodiaController::class, 'devolver'])->where('codigo', $codigoDossie);
            Route::post('/dossies/{codigo}/congelamento', [CustodiaController::class, 'congelar'])->where('codigo', $codigoDossie);
            Route::post('/dossies/{codigo}/congelamento/liberar', [CustodiaController::class, 'liberar'])->where('codigo', $codigoDossie);
            Route::post('/caixas/{codigo}/movimentacoes', [CustodiaController::class, 'movimentarCaixa'])->where('codigo', '[A-Za-z0-9-]{2,40}')->middleware('modulo:campo');
            Route::post('/lotes/{codigo}/amostragem', [GestaoController::class, 'sortearAmostra'])->where('codigo', '[A-Za-z0-9-]{2,20}');
            Route::post('/amostragens/{id}/decisao', [GestaoController::class, 'decidirAmostra'])->whereNumber('id');
            Route::post('/gestao/alertas/gerar', [GestaoController::class, 'gerarAlertas']);
            Route::post('/lai/pedidos', [LaiController::class, 'registrar'])->middleware('modulo:portal_lai');
            Route::post('/lai/pedidos/{protocolo}/prorrogacao', [LaiController::class, 'prorrogar'])->where('protocolo', $protocolo)->middleware('modulo:portal_lai');
            Route::post('/lai/pedidos/{protocolo}/resposta', [LaiController::class, 'responder'])->where('protocolo', $protocolo)->middleware('modulo:portal_lai');
            Route::post('/lai/versoes/{id}/publicacao', [LaiController::class, 'publicar'])->whereNumber('id')->middleware('modulo:portal_lai');
            Route::post('/lai/versoes/{id}/retirada', [LaiController::class, 'despublicar'])->whereNumber('id')->middleware('modulo:portal_lai');
            Route::post('/assistente/propostas', [AssistenteController::class, 'propor']);
            Route::post('/estacao/recebimentos/{id}/vinculo', [EstacaoController::class, 'vincular'])->whereNumber('id')->middleware('modulo:estacao');
            Route::post('/assistente/propostas/{id}/decisao', [AssistenteController::class, 'decidir'])->whereNumber('id');
        });
        Route::middleware('throttle:6,1,exportacoes')->group(function () {
            Route::post('/gestao/exportacoes', [GestaoController::class, 'exportar'])->middleware('modulo:exportacao');
            Route::post('/gestao/exportacoes/{id}/relatorio-devolucao', [GestaoController::class, 'relatorioDevolucao'])->whereNumber('id')->middleware('modulo:exportacao');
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
