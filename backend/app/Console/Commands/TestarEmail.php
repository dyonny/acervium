<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Manda um e-mail de teste para conferir o SMTP do servidor (MAIL_* no .env). Sem argumento, manda para o
 * PROPOSTA_EMAIL, o mesmo endereço que recebe os pedidos de proposta do site. Mostra a configuração, nunca a senha.
 */
class TestarEmail extends Command
{
    protected $signature = 'acervium:testar-email {destino? : e-mail que recebe o teste (padrão: PROPOSTA_EMAIL)}';

    protected $description = 'Manda um e-mail de teste para conferir a configuração de envio (SMTP)';

    public function handle(): int
    {
        $destino = $this->argument('destino') ?: config('acervium.proposta_email');
        if (blank($destino) || ! filter_var($destino, FILTER_VALIDATE_EMAIL)) {
            $this->error('Informe um e-mail válido (acervium:testar-email nome@exemplo.com.br) ou defina PROPOSTA_EMAIL.');

            return self::FAILURE;
        }

        $mailer = (string) config('mail.default');
        $this->line('Envio: '.$mailer.($mailer === 'smtp' ? ' ('.config('mail.mailers.smtp.host').':'.config('mail.mailers.smtp.port').')' : ''));
        $this->line('Remetente: '.config('mail.from.address'));
        if (in_array($mailer, ['log', 'array'], true)) {
            $this->warn("MAIL_MAILER={$mailer}: o e-mail não sai do servidor (vai para o log). Configure o SMTP no .env.");
        }

        try {
            Mail::raw(
                "Teste de envio do Acervium.\n\nSe você recebeu esta mensagem, os avisos de pedido de proposta do site vão chegar neste endereço.\n",
                fn ($mensagem) => $mensagem->to($destino)->subject('Acervium: teste de envio de e-mail')
            );
        } catch (Throwable $e) {
            $this->error('Falhou: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Enviado para {$destino}. Confira a caixa de entrada (e o spam).");

        return self::SUCCESS;
    }
}
