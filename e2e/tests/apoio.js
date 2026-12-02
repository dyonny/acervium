// Funções comuns dos testes do protótipo. Não é um arquivo de teste (não termina em .spec.js).
// Precisa dos usuários criados por e2e/preparar-usuarios.sh e da variável E2E_SENHA.
const { expect } = require('@playwright/test');
const crypto = require('crypto');

const SENHA = process.env.E2E_SENHA;
// Segredo do aplicativo autenticador das contas de teste com segundo fator (admin, gestoras e equipe da plataforma).
const SEGREDO = process.env.E2E_TOTP_SEGREDO;

// TOTP (RFC 6238, SHA-1, 30 s, 6 dígitos): mesma conta do servidor (App\Support\Totp).
function totp(base32, instante = Date.now()) {
  const alfabeto = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  let bits = '';
  for (const c of base32.replace(/[\s=]+/g, '').toUpperCase()) bits += alfabeto.indexOf(c).toString(2).padStart(5, '0');
  const chave = Buffer.from(bits.match(/.{8}/g).map((b) => parseInt(b, 2)));
  const contador = Buffer.alloc(8);
  contador.writeBigUInt64BE(BigInt(Math.floor(instante / 1000 / 30)));
  const h = crypto.createHmac('sha1', chave).update(contador).digest();
  const o = h[19] & 0x0f;
  const v = ((h[o] & 0x7f) << 24) | (h[o + 1] << 16) | (h[o + 2] << 8) | h[o + 3];
  return String(v % 1e6).padStart(6, '0');
}

// Cada código vale uma vez no servidor. O servidor aceita o do intervalo atual, o anterior e o próximo: usa um que
// este processo ainda não usou; se outro processo (testes em paralelo) usou, tenta o seguinte.
const usados = new Map();
function esperarProximoIntervalo() {
  return new Promise((r) => setTimeout(r, 30000 - (Date.now() % 30000) + 500));
}
async function codigoLivre(email, segredo) {
  const ja = usados.get(email) || new Set();
  usados.set(email, ja);
  for (const desvio of [0, 30000, -30000]) {
    const c = totp(segredo, Date.now() + desvio);
    if (!ja.has(c)) { ja.add(c); return c; }
  }
  await esperarProximoIntervalo();
  return codigoLivre(email, segredo);
}

// Depois da senha: se o servidor pedir o código do autenticador, digita.
async function passarPeloCodigo(page, email, segredo = SEGREDO) {
  if (!/\/entrar\/codigo$/.test(new URL(page.url()).pathname)) return;
  if (!segredo) throw new Error('Esta conta tem segundo fator: defina E2E_TOTP_SEGREDO (o mesmo usado em e2e/preparar-usuarios.sh).');
  for (let tentativa = 0; tentativa < 4; tentativa++) {
    await page.getByLabel(/Código de 6 dígitos/).fill(await codigoLivre(email, segredo));
    await page.click('button[type=submit]');
    await page.waitForLoadState('load');
    if (!/\/entrar\/codigo$/.test(new URL(page.url()).pathname)) return;
  }
}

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
  await page.waitForLoadState('load');
  await passarPeloCodigo(page, email);
  await expect(page).toHaveURL(/\/$/);
}

// Grava a escolha do aviso de cookies antes de abrir a página (o aviso fixo no rodapé não cobre os cliques dos testes).
async function escolherCookies(page, valor = 'nao') {
  const base = process.env.E2E_BASE_URL || 'http://127.0.0.1:8000';
  await page.context().addCookies([{ name: 'acervium_estatisticas', value: valor, url: base }]);
}

module.exports = { gestora, consultaProto, exigirSenha, vigiarConsole, entrar, totp, passarPeloCodigo, escolherCookies };
