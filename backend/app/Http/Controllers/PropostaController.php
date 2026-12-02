<?php

namespace App\Http\Controllers;

use App\Mail\NovoPedidoProposta;
use App\Models\PedidoProposta;
use App\Support\ArmadilhaTempo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Formulário "Pedir proposta" do site público (POST /proposta).
 *
 * - Com JS, responde JSON e a página mostra a confirmação sem recarregar; sem JS, volta para /#contato.
 * - Anti-robô sem terceiros: campo-armadilha (honeypot) "pagina_web", invisível para pessoas, e armadilha de tempo
 *   (ArmadilhaTempo: carimbo assinado de quando a página abriu; envio em menos de 3 s, sem carimbo ou com carimbo
 *   forjado é de robô). Robô recebe a mesma confirmação, mas nada é gravado.
 * - Limite geral de pedidos por dia (PROPOSTA_LIMITE_DIARIO, padrão 100), contra robô que troca de IP.
 * - Limite: 5 pedidos por hora por IP. A chave é um HMAC do IP (com a APP_KEY) e vive só no cache, por 1 hora.
 *   O IP não vai para o banco (LGPD).
 * - O pedido é gravado antes do e-mail: se o e-mail falhar, o pedido não se perde.
 */
class PropostaController extends Controller
{
    public const CONFIRMACAO = 'Pedido enviado. Respondemos em até 2 dias úteis.';

    public const LIMITE_POR_HORA = 5;

    public function enviar(Request $request): JsonResponse|RedirectResponse
    {
        $chave = 'proposta:'.hash_hmac('sha256', (string) $request->ip(), (string) config('app.key'));

        if (RateLimiter::tooManyAttempts($chave, self::LIMITE_POR_HORA)) {
            $minutos = max(1, (int) ceil(RateLimiter::availableIn($chave) / 60));

            return $this->erro($request, 429, "Recebemos muitos pedidos deste endereço na última hora. Tente de novo em {$minutos} min.");
        }

        $limiteDiario = max(1, (int) config('acervium.proposta_limite_diario'));
        if (RateLimiter::tooManyAttempts('proposta:dia', $limiteDiario)) {
            return $this->erro($request, 429, 'Recebemos muitos pedidos hoje. Tente de novo amanhã ou escreva para contato@acervium.com.br.');
        }

        if (filled($request->input('pagina_web')) || ! ArmadilhaTempo::pareceHumano($request->input(ArmadilhaTempo::CAMPO))) {
            RateLimiter::hit($chave, 3600);

            return $this->sucesso($request);
        }

        $validador = Validator::make($request->all(), [
            'nome' => ['required', 'string', 'max:120'],
            'cargo' => ['nullable', 'string', 'max:120'],
            'orgao' => ['required', 'string', 'max:160'],
            'uf' => ['nullable', Rule::in(PedidoProposta::UFS)],
            'email' => ['required', 'string', 'email', 'max:190'],
            'whatsapp' => ['nullable', 'string', 'max:30', 'regex:/^[0-9()+\-.\s]{8,30}$/'],
            'tamanho' => ['required', Rule::in(array_keys(PedidoProposta::TAMANHOS))],
            'mensagem' => ['nullable', 'string', 'max:2000'],
            'consentimento' => ['accepted'],
        ], [
            'required' => 'Preencha :attribute.',
            'email' => 'Informe um e-mail válido, como nome@prefeitura.gov.br.',
            'max' => ':Attribute pode ter até :max caracteres.',
            'in' => 'Escolha uma opção da lista.',
            'whatsapp.regex' => 'Informe o WhatsApp só com números, DDD e, se quiser, parênteses ou traço.',
            'consentimento.accepted' => 'Para enviarmos a proposta, marque que concorda com o uso dos seus dados.',
        ], [
            'nome' => 'o nome', 'cargo' => 'o cargo', 'orgao' => 'a prefeitura ou órgão', 'uf' => 'o estado',
            'email' => 'o e-mail', 'whatsapp' => 'o WhatsApp', 'tamanho' => 'o tamanho do arquivo', 'mensagem' => 'a mensagem',
        ]);

        if ($validador->fails()) {
            if ($request->expectsJson()) {
                return response()->json(['mensagem' => 'Confira os campos destacados.', 'erros' => $validador->errors()->toArray()], 422);
            }

            return redirect()->to(url('/').'#contato')->withErrors($validador, 'proposta')->withInput();
        }

        $dados = $validador->safe()->except('consentimento');
        $pedido = PedidoProposta::query()->create([...$dados, 'consentimento_em' => now()]);
        RateLimiter::hit($chave, 3600);
        RateLimiter::hit('proposta:dia', 86400);
        $this->avisarEquipe($pedido);

        return $this->sucesso($request);
    }

    private function avisarEquipe(PedidoProposta $pedido): void
    {
        $destino = config('acervium.proposta_email');
        if (blank($destino)) {
            Log::warning('PROPOSTA_EMAIL não configurado: o pedido de proposta nº '.$pedido->id.' ficou só no banco.');

            return;
        }
        try {
            Mail::to($destino)->send(new NovoPedidoProposta($pedido));
            $pedido->update(['email_enviado_em' => now()]);
        } catch (Throwable $e) {
            // O pedido já está gravado; a falha do e-mail vai para o log e quem pediu vê a confirmação.
            report($e);
        }
    }

    private function sucesso(Request $request): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['mensagem' => self::CONFIRMACAO])
            : redirect()->to(url('/').'#contato')->with('proposta_enviada', self::CONFIRMACAO);
    }

    private function erro(Request $request, int $status, string $mensagem): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['mensagem' => $mensagem], $status)
            : redirect()->to(url('/').'#contato')->withErrors(['geral' => $mensagem], 'proposta')->withInput();
    }
}
