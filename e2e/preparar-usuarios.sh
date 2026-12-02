#!/usr/bin/env bash
# Cria (ou atualiza) os usuários usados pelos testes de ponta a ponta, com a senha dada em E2E_SENHA.
# Não é para produção. Rodar a partir da raiz do repositório, depois de migrate:
#   E2E_SENHA='uma-senha-de-teste-123' bash e2e/preparar-usuarios.sh
set -euo pipefail

: "${E2E_SENHA:?Defina E2E_SENHA com a senha dos usuários de teste}"

DIR="$(cd "$(dirname "$0")/../backend" && pwd)"
cd "$DIR"

# Nunca em produção: as contas de teste têm senha e segredo conhecidos.
if grep -qE '^APP_ENV=production' .env 2>/dev/null || [ "${APP_ENV:-}" = "production" ]; then
  echo "Recusado: APP_ENV=production. Este script é só para teste." >&2
  exit 1
fi

php artisan tinker --execute="
\$orgao = App\Models\Orgao::query()->firstOrCreate(['sigla' => 'ROS'], ['nome' => 'Prefeitura Municipal de Rosário – MA', 'uf' => 'MA', 'demonstracao' => true]);
\$contas = [];
for (\$i = 1; \$i <= 5; \$i++) { \$contas[] = ['e2e-consulta-'.\$i.'@teste.exemplo.gov.br', 'consulta']; }
\$contas[] = ['e2e-admin@teste.exemplo.gov.br', 'admin'];
// Gestoras dos testes do protótipo: uma conta por teste e projeto, para não esbarrar no limite de 5 logins por minuto.
for (\$i = 1; \$i <= 20; \$i++) { \$contas[] = ['e2e-gestora-'.\$i.'@teste.exemplo.gov.br', 'gestora']; }
// Consultas dos testes do protótipo (permissão): separadas das contas de rodízio do sistema.spec.js.
for (\$i = 1; \$i <= 4; \$i++) { \$contas[] = ['e2e-consulta-p-'.\$i.'@teste.exemplo.gov.br', 'consulta']; }
// Operadores da leitura de caixa pelo celular (/campo): desktop 1, celular 2.
for (\$i = 1; \$i <= 2; \$i++) { \$contas[] = ['e2e-operador-'.\$i.'@teste.exemplo.gov.br', 'operador']; }
foreach (\$contas as [\$email, \$perfil]) {
    App\Models\User::updateOrCreate(['email' => \$email], [
        'name' => 'E2E '.\$perfil,
        'password' => getenv('E2E_SENHA'),
        'orgao_id' => \$orgao->id,
        'perfil' => \$perfil,
        'fundo_id' => null,
        'ativo' => true,
    ]);
}
// Equipe da plataforma (sem órgão), com o segredo do autenticador vindo de E2E_TOTP_SEGREDO.
// Uma conta por projeto: o código do autenticador só vale uma vez.
if (getenv('E2E_TOTP_SEGREDO')) {
    for (\$i = 1; \$i <= 2; \$i++) {
        \$p = App\Models\User::updateOrCreate(['email' => 'e2e-plataforma-'.\$i.'@teste.exemplo.gov.br'], [
            'name' => 'E2E plataforma', 'password' => getenv('E2E_SENHA'), 'orgao_id' => null,
            'perfil' => 'plataforma', 'fundo_id' => null, 'ativo' => true,
        ]);
        \$p->forceFill(['totp_secret' => getenv('E2E_TOTP_SEGREDO')])->save();
    }
}
// Segundo fator: admin e gestoras de teste com o autenticador cadastrado (segredo E2E_TOTP_SEGREDO); obrigatório para esses perfis.
if (getenv('E2E_TOTP_SEGREDO')) {
    App\Models\User::query()->where('email', 'like', 'e2e-%')->whereIn('perfil', ['admin', 'gestora'])
        ->where('email', 'not like', 'e2e-cadastro-2fa-%')->get()
        ->each(fn (\$u) => \$u->forceFill(['totp_secret' => getenv('E2E_TOTP_SEGREDO'), 'codigos_recuperacao' => null])->save());
}
// Contas do teste de cadastro do autenticador (desktop 1, celular 2): sempre começam sem autenticador.
for (\$i = 1; \$i <= 2; \$i++) {
    \$u = App\Models\User::updateOrCreate(['email' => 'e2e-cadastro-2fa-'.\$i.'@teste.exemplo.gov.br'], [
        'name' => 'E2E cadastro 2FA', 'password' => getenv('E2E_SENHA'), 'orgao_id' => \$orgao->id,
        'perfil' => 'gestora', 'fundo_id' => null, 'ativo' => true,
    ]);
    \$u->forceFill(['totp_secret' => null, 'codigos_recuperacao' => null])->save();
}
echo 'USUARIOS_E2E_OK';
" | grep -q USUARIOS_E2E_OK && echo "Usuários de teste prontos."

# Site público: o teste do formulário envia um pedido de verdade e o limite é de 5 por hora por IP.
# Zera esse limite para 127.0.0.1, para a suíte poder rodar várias vezes seguidas.
php artisan tinker --execute="Illuminate\Support\Facades\RateLimiter::clear('proposta:'.hash_hmac('sha256', '127.0.0.1', (string) config('app.key'))); echo 'LIMITE_OK';" \
  | grep -q LIMITE_OK && echo "Limite do formulário de proposta zerado."
