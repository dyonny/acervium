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
            'fundos' => Fundo::query()->orderBy('nome_curto')->get(['sigla', 'nome_curto']),
        ]);
    }

    /**
     * Protótipo de design (página única com dados simulados no navegador).
     * Servido só para revisão visual. Não é a aplicação: a aplicação é o explorador.
     */
    public function prototipo(): Response
    {
        $caminho = base_path('../prototipo/index.html');

        abort_unless(File::exists($caminho), 404);

        return response(File::get($caminho), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /** Ativos do protótipo, em lista fechada. Nada além disso é servido. */
    public function prototipoAsset(string $arquivo): Response
    {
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
