<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\OrgaoAtual;
use App\Support\Totp;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Cadastra (ou renova o segundo fator de) um usuário da equipe da plataforma. A senha e o segredo do
 * autenticador aparecem UMA vez no terminal; no banco, a senha fica em hash e o segredo cifrado.
 * Usuário da plataforma não tem órgão e não acessa as telas dos clientes.
 */
class CriarUsuarioPlataforma extends Command
{
    protected $signature = 'acervium:plataforma-usuario {email} {nome} {--renovar-segundo-fator : gera novo segredo do autenticador para um usuário existente}';

    protected $description = 'Cadastra usuário da equipe da plataforma, com senha e segredo do autenticador mostrados uma vez';

    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('E-mail inválido.');

            return self::FAILURE;
        }
        $existente = User::query()->where('email', $email)->first();
        if ($existente && ! OrgaoAtual::ehPlataforma($existente)) {
            $this->error('Esse e-mail é de um usuário de cliente; use outro.');

            return self::FAILURE;
        }
        $segredo = Totp::novoSegredo();
        if ($existente) {
            if (! $this->option('renovar-segundo-fator')) {
                $this->error('Usuário já existe. Use --renovar-segundo-fator para gerar novo segredo.');

                return self::FAILURE;
            }
            $existente->forceFill(['totp_secret' => $segredo])->save();
            // Sessões abertas com o segredo antigo deixam de valer.
            if (config('session.driver') === 'database') {
                \Illuminate\Support\Facades\DB::table(config('session.table', 'sessions'))->where('user_id', $existente->id)->delete();
            }
            \App\Models\Auditoria::registrar(null, 'plataforma.segundo_fator_renovado', 'usuario:'.$existente->id, ['via' => 'terminal']);
            $this->info('Segundo fator renovado para '.$email.'.');
        } else {
            $senha = Str::password(20);
            $usuario = User::query()->create(['name' => (string) $this->argument('nome'), 'email' => $email, 'password' => $senha,
                'orgao_id' => null, 'perfil' => OrgaoAtual::PERFIL_PLATAFORMA, 'fundo_id' => null, 'ativo' => true]);
            $usuario->forceFill(['totp_secret' => $segredo])->save();
            \App\Models\Auditoria::registrar(null, 'plataforma.usuario_criado', 'usuario:'.$usuario->id, ['via' => 'terminal']);
            $this->info('Usuário da plataforma criado: '.$email);
            $this->line('Senha (só aparece agora): '.$senha);
        }
        $this->line('Segredo do autenticador (só aparece agora): '.$segredo);
        $this->line('Endereço para o aplicativo autenticador: '.Totp::uri($segredo, $email));

        return self::SUCCESS;
    }
}
