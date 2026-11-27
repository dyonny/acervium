// Painel da plataforma no navegador: login com senha e código do autenticador, lista de clientes e ficha com
// as abas. E "Meu contrato" para o admin do cliente. Sem erro no console.
// Precisa de E2E_TOTP_SEGREDO (o mesmo usado em e2e/preparar-usuarios.sh) e do PlataformaSeeder.
const crypto = require('crypto');
const { test, expect } = require('@playwright/test');
const { exigirSenha, vigiarConsole, entrar } = require('./apoio');

const SEGREDO = process.env.E2E_TOTP_SEGREDO;
const SENHA = process.env.E2E_SENHA;

// TOTP (RFC 6238, SHA-1, 30 s, 6 dígitos): mesma conta do servidor (App\Support\Totp).
function totp(base32, instante = Date.now()) {
  const alfabeto = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  let bits = '';
  for (const c of base32.replace(/=+$/, '').toUpperCase()) bits += alfabeto.indexOf(c).toString(2).padStart(5, '0');
  const chave = Buffer.from(bits.match(/.{8}/g).map((b) => parseInt(b, 2)));
  const contador = Buffer.alloc(8);
  contador.writeBigUInt64BE(BigInt(Math.floor(instante / 1000 / 30)));
  const h = crypto.createHmac('sha1', chave).update(contador).digest();
  const o = h[19] & 0x0f;
  const v = ((h[o] & 0x7f) << 24) | (h[o + 1] << 16) | (h[o + 2] << 8) | h[o + 3];
  return String(v % 1e6).padStart(6, '0');
}

test.beforeAll(() => exigirSenha());

test('equipe da plataforma entra com o código do autenticador e vê os clientes', async ({ page }, testInfo) => {
  test.skip(!SEGREDO, 'Defina E2E_TOTP_SEGREDO para testar o painel da plataforma.');
  const erros = vigiarConsole(page);
  const email = `e2e-plataforma-${testInfo.project.name === 'celular' ? 2 : 1}@teste.exemplo.gov.br`;
  await page.goto('/entrar');
  await page.fill('#email', email);
  await page.fill('#password', SENHA);
  await page.click('button[type=submit]');
  await expect(page).toHaveURL(/\/entrar\/codigo$/);
  await expect(page.getByRole('heading', { name: 'Código do autenticador' })).toBeVisible();
  await page.getByLabel('Código de 6 dígitos').fill(totp(SEGREDO));
  await page.getByRole('button', { name: 'Confirmar' }).click();

  await expect(page).toHaveURL(/\/plataforma$/);
  await expect(page.getByRole('heading', { level: 1, name: 'Painel da plataforma' })).toBeVisible();
  const tabela = page.getByRole('table', { name: 'Clientes' });
  await expect(tabela).toContainText('Prefeitura Municipal de Rosário – MA');
  await expect(tabela).toContainText('Câmara Municipal de Rosário – MA');

  await tabela.getByRole('link', { name: 'Câmara Municipal de Rosário – MA' }).click();
  const abas = page.getByRole('navigation', { name: 'Seções do cliente' });
  await expect(abas.getByRole('link', { name: 'Cadastro' })).toHaveAttribute('aria-current', 'page');
  await abas.getByRole('link', { name: 'Contrato e plano' }).click();
  await expect(page.getByRole('heading', { name: 'Contrato vigente', exact: true })).toBeVisible();
  await expect(page.locator('main')).toContainText('DEMO-003/2026');
  await abas.getByRole('link', { name: 'Módulos' }).click();
  await expect(page.getByLabel('Pedidos LAI e portal da transparência')).toHaveValue('plano');
  await abas.getByRole('link', { name: 'Implantação' }).click();
  await expect(page.locator('main')).toContainText('2 de 8 etapas concluídas');
  await abas.getByRole('link', { name: 'Preservação digital' }).click();
  await expect(page.getByRole('heading', { name: 'Espaço de armazenamento' })).toBeVisible();
  expect(erros).toEqual([]);
});

test('admin do cliente vê Meu contrato e não entra no painel da plataforma', async ({ page }, testInfo) => {
  test.skip(testInfo.project.name === 'celular', 'Conta de admin compartilhada: uma vez basta.');
  const erros = vigiarConsole(page);
  await entrar(page, process.env.E2E_EMAIL_ADMIN || 'e2e-admin@teste.exemplo.gov.br');
  await page.getByRole('link', { name: 'Meu contrato' }).first().click();
  await expect(page.getByRole('heading', { level: 1, name: 'Meu contrato' })).toBeVisible();
  await expect(page.locator('main')).toContainText('DEMO-012/2026');
  await expect(page.getByRole('table', { name: 'Uso em relação às franquias' })).toBeVisible();
  const resposta = await page.goto('/plataforma');
  expect(resposta.status()).toBe(403);
  expect(erros.filter((e) => !e.includes('403'))).toEqual([]);
});
