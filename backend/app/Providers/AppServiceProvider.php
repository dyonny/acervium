<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Senhas vazadas (RegraSenha): consulta ao Have I Been Pwned com no máximo 5 s (o padrão do Laravel é 30 s).
        $this->app->singleton(\Illuminate\Contracts\Validation\UncompromisedVerifier::class,
            fn ($app) => new \Illuminate\Validation\NotPwnedVerifier($app[\Illuminate\Http\Client\Factory::class], 5));

        // Fila de OCR: Redis em produção (worker Python), memória em teste.
        $this->app->singleton(\App\Servicos\Ocr\FilaOcr::class, fn () => config('acervium.ocr.driver') === 'memoria'
            ? new \App\Servicos\Ocr\FilaOcrMemoria
            : new \App\Servicos\Ocr\FilaOcrRedis(config('acervium.ocr.fila_pedidos'), config('acervium.ocr.fila_resultados')));

        // Assinador do volume: só o de TESTE nesta rodada; o ICP-Brasil real entra atrás da mesma interface.
        $this->app->singleton(\App\Servicos\Certificacao\Assinador::class, fn () => config('acervium.certificacao.assinador') !== 'teste'
            ? throw new \RuntimeException('Assinador "'.config('acervium.certificacao.assinador').'" não existe nesta versão: só o de teste (ICP-Brasil fica para a próxima rodada).')
            : new \App\Servicos\Certificacao\AssinadorTeste(
            config('acervium.certificacao.certificado'),
            config('acervium.certificacao.chave_privada'),
            config('acervium.certificacao.senha'),
        ));
        $this->app->singleton(\App\Servicos\Certificacao\CarimboTempo::class, \App\Servicos\Certificacao\CarimboTempoTeste::class);

        // Assinatura por toque: a versão assinada é montada por um script Python (pikepdf + reportlab).
        $this->app->singleton(\App\Servicos\Assinatura\GeradorPdfAssinado::class, \App\Servicos\Assinatura\GeradorPdfAssinadoPython::class);

        // Busca por folha: banco agora; OpenSearch (com analisador em português) entra atrás da mesma interface.
        $this->app->singleton(\App\Busca\BuscaFolhas::class, \App\Busca\BuscaFolhasBanco::class);

        // Assistente de IA (seção 13, item 14): desligado por padrão; um provedor real entra atrás da interface.
        $this->app->singleton(\App\Servicos\Assistente\ProvedorAssistente::class, fn () => match (config('acervium.assistente.provedor')) {
            'desligado', null, '' => new \App\Servicos\Assistente\AssistenteDesligado,
            default => throw new \RuntimeException('Provedor de assistente "'.config('acervium.assistente.provedor').'" não existe nesta versão.'),
        });
    }

    /**
     * Bootstrap any application services.
     *
     * Login: 5 tentativas por minuto por par (e-mail, IP). Limite por IP sozinho
     * deixaria um atacante trocar de e-mail sem parar; por e-mail sozinho, um
     * atacante bloquearia um servidor legítimo de propósito.
     */
    public function boot(): void
    {
        // @ativo('css/site.css'): endereço do estático com a versão do conteúdo (App\Support\Ativo), para o
        // cache do Nginx e da Cloudflare não entregar arquivo antigo depois de um deploy.
        Blade::directive('ativo', fn (string $caminho) => "<?php echo e(\App\Support\Ativo::url({$caminho})); ?>");

        RateLimiter::for('login', function (Request $request) {
            $chave = mb_strtolower((string) $request->input('email')).'|'.$request->ip();

            return Limit::perMinute(5)->by($chave)->response(function () {
                return back()->withErrors([
                    'email' => 'Muitas tentativas. Aguarde um minuto e tente de novo.',
                ])->withInput(request()->except('password'));
            });
        });
    }
}
