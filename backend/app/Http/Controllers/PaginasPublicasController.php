<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

/** Páginas públicas, sem sessão: apresentação, privacidade e prazos da LAI. */
class PaginasPublicasController extends Controller
{
    public function apresentacao(): View
    {
        return view('publico.apresentacao');
    }

    public function privacidade(): View
    {
        return view('publico.privacidade');
    }

    public function termosLai(): View
    {
        return view('publico.termos-lai');
    }
}
