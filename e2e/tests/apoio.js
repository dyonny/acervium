// Funções comuns dos testes do protótipo. Não é um arquivo de teste (não termina em .spec.js).
// Precisa dos usuários criados por e2e/preparar-usuarios.sh e da variável E2E_SENHA.
const { expect } = require('@playwright/test');

const SENHA = process.env.E2E_SENHA;

// Uma conta por teste e projeto: o login aceita 5 tentativas por minuto por e-mail.
// Gestoras: desktop usa e2e-gestora-1 a 10; celular, 11 a 20. Cada teste usa um n diferente (1 a 10).
// Números em uso: organização 1 e 2; captura 3 e 4; processo 5; busca 6; capas 7; conferência 8; OCR 9.
function gestora(testInfo, n) {
  const base = testInfo.project.name === 'celular' ? 10 : 0;
  return `e2e-gestora-${base + n}@teste.exemplo.gov.br`;
}

// Consultas dos testes de permissão do protótipo: desktop usa 1 e 2; celular, 3 e 4. Em uso: processo 1; busca 2.
function consultaProto(testInfo, n) {
  const base = testInfo.project.name === 'celular' ? 2 : 0;
  return `e2e-consulta-p-${base + n}@teste.exemplo.gov.br`;
}

function exigirSenha() {
  if (!SENHA) throw new Error('Defina E2E_SENHA (a mesma usada em e2e/preparar-usuarios.sh).');
}

// Junta erros do console e exceções não tratadas; o teste confere que a lista termina vazia.
function vigiarConsole(page) {
  const erros = [];
  page.on('console', (m) => { if (m.type() === 'error') erros.push(m.text()); });
  page.on('pageerror', (e) => erros.push(e.message));
  return erros;
}

async function entrar(page, email) {
  await page.goto('/entrar');
  await page.fill('#email', email);
  await page.fill('#password', SENHA);
  await page.click('button[type=submit]');
  await expect(page).toHaveURL(/\/$/);
}

// Grava a escolha do aviso de cookies antes de abrir a página (o aviso fixo no rodapé não cobre os cliques dos testes).
async function escolherCookies(page, valor = 'nao') {
  const base = process.env.E2E_BASE_URL || 'http://127.0.0.1:8000';
  await page.context().addCookies([{ name: 'acervium_estatisticas', value: valor, url: base }]);
}

module.exports = { gestora, consultaProto, exigirSenha, vigiarConsole, entrar, escolherCookies };
