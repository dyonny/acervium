// Funções comuns dos testes do protótipo. Não é um arquivo de teste (não termina em .spec.js).
// Precisa dos usuários criados por e2e/preparar-usuarios.sh e da variável E2E_SENHA.
const { expect } = require('@playwright/test');

const SENHA = process.env.E2E_SENHA;

// Uma gestora por teste e projeto: o login aceita 5 tentativas por minuto por e-mail.
// Desktop usa e2e-gestora-1 a 4; celular, 5 a 8. Cada arquivo de teste usa um número diferente (n de 1 a 4).
function gestora(testInfo, n) {
  const base = testInfo.project.name === 'celular' ? 4 : 0;
  return `e2e-gestora-${base + n}@teste.exemplo.gov.br`;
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

module.exports = { gestora, exigirSenha, vigiarConsole, entrar };
