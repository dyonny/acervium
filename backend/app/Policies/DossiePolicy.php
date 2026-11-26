<?php

namespace App\Policies;

use App\Models\Dossie;
use App\Models\User;
use App\Support\Acesso;

/**
 * Permissão sobre dossiês, aplicada no servidor (especificação, seção 10, regra 9).
 * Ver: mesma regra dos documentos (nível de sigilo do perfil e secretaria do usuário).
 * Certificar, justificar, corrigir metadado e juntar: só gestora e admin, e só o que eles podem ver.
 * Quem não pode ver recebe "não encontrado", igual a um dossiê inexistente (o controlador cuida disso).
 */
class DossiePolicy
{
    private const PERFIS_ARQUIVISTICOS = ['gestora', 'admin'];

    public function view(User $usuario, Dossie $dossie): bool
    {
        return $usuario->ativo && Acesso::podeDossie($usuario, $dossie);
    }

    public function gerir(User $usuario, Dossie $dossie): bool
    {
        return $this->view($usuario, $dossie) && in_array($usuario->perfil, self::PERFIS_ARQUIVISTICOS, true);
    }
}
