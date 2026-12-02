<?php

namespace App\Support;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

/**
 * Segundo fator (aplicativo autenticador) dos usuários das prefeituras.
 *
 * - Obrigatório para os perfis de config('acervium.segundo_fator_obrigatorio') (admin e gestora: veem sigiloso ou
 *   gerenciam usuários); opcional para os demais, que podem ligar em "Segurança da conta".
 * - Quem tem autenticador digita o código no login (AuthController::confirmarCodigo). Quem é obrigado e ainda não
 *   tem cadastra na primeira entrada (middleware ExigeSegundoFator leva à tela de cadastro).
 * - Códigos de recuperação: 8, cada um vale uma vez; o banco guarda só os hashes.
 * - A equipe da plataforma tem o fluxo próprio (EhPlataforma), com o mesmo código no login.
 */
final class SegundoFator
{
    /** Marca na sessão de que o login passou pelo código (ou o cadastro foi feito nesta sessão). */
    public const SESSAO = 'login.segundo_fator';

    /** Segredo novo, ainda não confirmado, durante o cadastro do autenticador. */
    public const SESSAO_CADASTRO = 'conta.segundo_fator_novo';

    public const QUANTOS_CODIGOS = 8;

    private const ALFABETO_CODIGO = 'abcdefghjkmnpqrstuvwxyz23456789';

    public static function obrigatorio(User $usuario): bool
    {
        return ! OrgaoAtual::ehPlataforma($usuario)
            && in_array($usuario->perfil, (array) config('acervium.segundo_fator_obrigatorio', ['admin', 'gestora']), true);
    }

    public static function ativo(User $usuario): bool
    {
        return filled($usuario->totp_secret);
    }

    public static function marcarConfirmado(Request $request, User $usuario): void
    {
        $request->session()->put(self::SESSAO, ['id' => $usuario->id, 'em' => time()]);
    }

    public static function confirmadoNaSessao(Request $request, User $usuario): bool
    {
        $marca = $request->session()->get(self::SESSAO);

        return is_array($marca) && ($marca['id'] ?? null) === $usuario->id;
    }

    /** Código de 6 dígitos do aplicativo; o mesmo código não serve duas vezes (quem o viu não entra depois). */
    public static function codigoValido(User $usuario, string $codigo): bool
    {
        $codigo = preg_replace('/\s+/', '', $codigo) ?? '';

        return self::ativo($usuario)
            && Totp::confere((string) $usuario->totp_secret, $codigo)
            && Cache::add('segundo-fator-usado:'.$usuario->id.':'.$codigo, true, 120);
    }

    /** Código de recuperação: confere e apaga (vale uma vez). */
    public static function usarCodigoDeRecuperacao(User $usuario, string $codigo): bool
    {
        $codigo = mb_strtolower(preg_replace('/\s+/', '', $codigo) ?? '');
        if (! preg_match('/^[a-z0-9]{5}-[a-z0-9]{5}$/', $codigo)) {
            return false;
        }
        $hashes = $usuario->codigos_recuperacao ?? [];
        foreach ($hashes as $i => $hash) {
            if (is_string($hash) && Hash::check($codigo, $hash)) {
                unset($hashes[$i]);
                $usuario->forceFill(['codigos_recuperacao' => array_values($hashes)])->save();

                return true;
            }
        }

        return false;
    }

    public static function codigosRestantes(User $usuario): int
    {
        return count($usuario->codigos_recuperacao ?? []);
    }

    /** @return list<string> os códigos em texto (mostrados uma vez); o banco fica só com os hashes. */
    public static function gerarCodigosDeRecuperacao(User $usuario): array
    {
        $codigos = [];
        for ($i = 0; $i < self::QUANTOS_CODIGOS; $i++) {
            $codigos[] = self::pedaco().'-'.self::pedaco();
        }
        $usuario->forceFill(['codigos_recuperacao' => array_map(fn (string $c) => Hash::make($c), $codigos)])->save();

        return $codigos;
    }

    public static function ativar(User $usuario, string $segredo): void
    {
        $usuario->forceFill(['totp_secret' => $segredo])->save();
    }

    public static function desligar(User $usuario): void
    {
        $usuario->forceFill(['totp_secret' => null, 'codigos_recuperacao' => null])->save();
    }

    /** QR do endereço otpauth:// como imagem SVG em data URI (a CSP aceita img-src data:). */
    public static function qrDataUri(string $conteudo): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd)))->writeString($conteudo);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /** Segredo em grupos de 4 letras, para digitar no aplicativo sem a câmera. */
    public static function segredoLegivel(string $segredo): string
    {
        return trim(chunk_split($segredo, 4, ' '));
    }

    private static function pedaco(): string
    {
        $s = '';
        for ($i = 0; $i < 5; $i++) {
            $s .= self::ALFABETO_CODIGO[random_int(0, strlen(self::ALFABETO_CODIGO) - 1)];
        }

        return $s;
    }
}
