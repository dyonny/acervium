<?php

namespace App\Http\Controllers;

use App\Models\Fundo;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;

class ExplorarController extends Controller
{
    public function index(): View
    {
        return view('explorar', [
            // Só as secretarias do órgão do usuário (multi-órgão).
            'fundos' => Fundo::query()->where('orgao_id', \App\Support\OrgaoAtual::exigir(auth()->user()))->orderBy('nome_curto')->get(['sigla', 'nome_curto']),
        ]);
    }

    /**
     * Protótipo de design (página única com dados simulados no navegador).
     * Exige sessão: o protótipo abre já no perfil do usuário logado, sem seletor.
     * Servido só para revisão visual. Não é a aplicação: a aplicação é o explorador.
     */
    public function prototipo(): \Symfony\Component\HttpFoundation\Response
    {
        abort_unless(config('acervium.prototipo'), 404); // desligado em produção (ACERVIUM_PROTOTIPO)
        $usuario = auth()->user();

        if (! $usuario || ! $usuario->ativo) {
            return redirect()->guest('/entrar');
        }

        $caminho = base_path('../prototipo/index.html');

        abort_unless(File::exists($caminho), 404);

        $html = File::get($caminho);
        $bloco = $this->blocoSessao($usuario);

        // Marcador <!--SESSAO--> no head do protótipo. Sem ele, o bloco entra antes do primeiro <script>.
        if (str_contains($html, '<!--SESSAO-->')) {
            $html = str_replace('<!--SESSAO-->', $bloco, $html);
        } else {
            $posicao = strpos($html, '<script');
            $html = $posicao === false ? $html.$bloco : substr_replace($html, $bloco, $posicao, 0);
        }

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * Sessão real em window.ACERVIUM_SESSAO e token CSRF em window.ACERVIUM_CSRF.
     * O JSON sai com escapes hex, então nenhum valor fecha a tag <script>.
     */
    private function blocoSessao(\App\Models\User $usuario): string
    {
        // Chave do perfil no backend (config/acervium.php) mapeada para a chave do protótipo.
        $mapa = [
            'gestora' => 'gestor',
            'comissao' => 'comissao',
            'consulta' => 'consulta',
            'ouvidoria' => 'ouvidoria',
            'operador' => 'operador',
            'auditor' => 'auditor',
            'admin' => 'admin',
        ];

        $perfil = (string) $usuario->perfil;
        abort_unless(array_key_exists($perfil, $mapa), 403);

        $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;

        $sessao = [
            'perfil' => $mapa[$perfil],
            'nome' => (string) $usuario->name,
            'papel' => (string) config("acervium.perfis.{$perfil}.papel", ''),
        ];

        return '<script>window.ACERVIUM_SESSAO='.json_encode($sessao, $flags).';'
            .'window.ACERVIUM_CSRF='.json_encode(csrf_token(), $flags).';</script>';
    }

    /** Ativos do protótipo, em lista fechada. Nada além disso é servido. */
    public function prototipoAsset(string $arquivo): Response
    {
        abort_unless(config('acervium.prototipo'), 404);
        $permitidos = ['acervium-logomarca.png', 'acervium-simbolo.png', 'favicon-32.png', 'favicon-64.png'];
        abort_unless(in_array($arquivo, $permitidos, true), 404);

        $caminho = base_path('../prototipo/assets/'.$arquivo);
        abort_unless(File::exists($caminho), 404);

        return response(File::get($caminho), 200, [
            'Content-Type' => File::mimeType($caminho) ?: 'application/octet-stream',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
