<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Local de armazenamento do acervo do cliente: principal, réplica e cópia fria fora de linha. Sem credenciais. */
class LocalArmazenamento extends Model
{
    public const PAPEIS = ['principal' => 'Principal', 'replica' => 'Réplica', 'fria' => 'Cópia fria (fora de linha)'];

    public const SITUACOES = ['ok' => 'Funcionando', 'alerta' => 'Com alerta', 'indisponivel' => 'Indisponível'];

    protected $table = 'locais_armazenamento';

    protected $guarded = [];

    protected $casts = [
        'bloqueio_exclusao' => 'boolean',
        'ultimo_backup_em' => 'datetime',
        'ultimo_teste_restauracao_em' => 'datetime',
    ];
}
