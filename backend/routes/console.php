<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// OCR: grava nas páginas o texto que o worker Python devolveu (especificação, seção 7, passo 7).
Schedule::command('acervium:ocr-resultados')->everyMinute()->withoutOverlapping();
// Alertas de prazo de guarda, LAI e empréstimo do original (seção 13, item 11).
Schedule::command('acervium:alertas')->dailyAt('06:00')->withoutOverlapping();
