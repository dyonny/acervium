<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

/**
 * Regra de senha usada em toda criação ou troca de senha do sistema.
 * Recusa também senha conhecida de vazamentos (Have I Been Pwned): só os 5 primeiros caracteres do SHA-1 saem do
 * servidor. Se o serviço estiver fora do ar, a senha é aceita (não trava ninguém). Tempo limite em AppServiceProvider.
 */
class RegraSenha
{
    public static function padrao(): Password
    {
        return Password::min(10)->letters()->numbers()->uncompromised();
    }
}
