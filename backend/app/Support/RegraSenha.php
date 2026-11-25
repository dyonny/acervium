<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

/** Regra de senha usada em toda criação ou troca de senha do sistema. */
class RegraSenha
{
    public static function padrao(): Password
    {
        return Password::min(10)->letters()->numbers();
    }
}
