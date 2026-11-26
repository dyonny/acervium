#!/usr/bin/env bash
# Cria (ou atualiza) os usuários usados pelos testes de ponta a ponta, com a senha dada em E2E_SENHA.
# Não é para produção. Rodar a partir da raiz do repositório, depois de migrate:
#   E2E_SENHA='uma-senha-de-teste-123' bash e2e/preparar-usuarios.sh
set -euo pipefail

: "${E2E_SENHA:?Defina E2E_SENHA com a senha dos usuários de teste}"

DIR="$(cd "$(dirname "$0")/../backend" && pwd)"
cd "$DIR"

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
echo 'USUARIOS_E2E_OK';
" | grep -q USUARIOS_E2E_OK && echo "Usuários de teste prontos."
