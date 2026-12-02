// Testes de ponta a ponta: entrada, perfis, menu e rota protegida.
// Rodam nos dois projetos (desktop e celular) definidos em playwright.config.js.
// Precisam dos usuários de teste criados por e2e/preparar-usuarios.sh (variável E2E_SENHA).
const { test, expect } = require('@playwright/test');
const { passarPeloCodigo } = require('./apoio');

const SENHA = process.env.E2E_SENHA;
// Cinco contas de consulta em rodízio: o login aceita 5 tentativas por minuto por e-mail,
// e os cenários entram várias vezes. Ver e2e/preparar-usuarios.sh.
const CONSULTAS = [1, 2, 3, 4, 5].map((n) => `e2e-consulta-${n}@teste.exemplo.gov.br`);
let proxima = 0;
function consulta() {
  return CONSULTAS[proxima++ % CONSULTAS.length];
}
const ADMIN = process.env.E2E_EMAIL_ADMIN || 'e2e-admin@teste.exemplo.gov.br';

async function entrar(page, email, senha) {
  await page.goto('/entrar');
  await page.fill('#email', email);
  await page.fill('#password', senha);
  await page.click('button[type=submit]');
  await page.waitForLoadState('load');
  await passarPeloCodigo(page, email); // admin e gestora têm segundo fator
}

test.beforeAll(() => {
  if (!SENHA) {
    throw new Error('Defina E2E_SENHA (a mesma usada em e2e/preparar-usuarios.sh).');
  }
});

test.describe('Entrada e segurança da tela de login', () => {
  test('visitante é levado ao login com aviso de sessão', async ({ page }) => {
    await page.goto('/auditoria'); // "/" mostra o site público ao visitante
    await expect(page).toHaveURL(/\/entrar\?motivo=sessao/);
    await expect(page.getByText('Sua sessão expirou')).toBeVisible();
  });

  test('senha errada mostra mensagem genérica, sem revelar o e-mail', async ({ page }) => {
    // E-mail inexistente e novo a cada execução: falhas repetidas bloqueiam o e-mail (ver BloqueioContaTest).
    await entrar(page, `e2e-inexistente-${Date.now()}@teste.exemplo.gov.br`, 'senha-errada-123');
    await expect(page.getByText('Usuário ou senha inválidos.')).toBeVisible();
    await expect(page).toHaveURL(/\/entrar$/);
  });

  test('esqueci a senha responde com a mensagem padrão', async ({ page }) => {
    await page.goto('/esqueci-senha');
    await page.fill('#email', 'nao-existe@teste.exemplo.gov.br');
    await page.click('button[type=submit]');
    await expect(page.getByText('Se o e-mail estiver cadastrado')).toBeVisible();
  });

  test('o prototipo exige login', async ({ page }) => {
    await page.goto('/prototipo');
    await expect(page).toHaveURL(/\/entrar/);
  });

  test('rodapé do login mostra o copyright', async ({ page }) => {
    await page.goto('/entrar');
    await expect(page.getByText('Acervium © 2026 - Desenvolvido por WeZ | Agência Digital')).toBeVisible();
  });

  test('tela de login não tem rolagem horizontal', async ({ page }) => {
    await page.goto('/entrar');
    const cabe = await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1);
    expect(cabe).toBe(true);
  });
});

test.describe('Perfis e menu', () => {
  test('consulta vê o acervo e não vê Auditoria nem Usuários no menu', async ({ page }) => {
    await entrar(page, consulta(), SENHA);
    await expect(page).toHaveURL(/\/$/);
    await expect(page.getByRole('navigation', { name: 'Principal' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Auditoria' })).toHaveCount(0);
    await expect(page.getByRole('link', { name: 'Usuários' })).toHaveCount(0);
  });

  test('consulta é barrada na área de auditoria', async ({ page }) => {
    await entrar(page, consulta(), SENHA);
    const resposta = await page.goto('/auditoria');
    expect(resposta.status()).toBe(403);
    await expect(page.getByText('Você não tem acesso a esta área')).toBeVisible();
  });

  test('admin vê Usuários e abre o formulário de novo usuário', async ({ page }) => {
    await entrar(page, ADMIN, SENHA);
    await page.goto('/usuarios');
    await expect(page.getByRole('link', { name: 'Novo usuário' })).toBeVisible();
    await page.getByRole('link', { name: 'Novo usuário' }).click();
    await expect(page.getByRole('heading', { name: 'Novo usuário' })).toBeVisible();
  });

  test('sair encerra a sessão e volta ao login', async ({ page }) => {
    await entrar(page, consulta(), SENHA);
    await page.getByRole('button', { name: 'Sair' }).click();
    await expect(page).toHaveURL(/\/entrar$/);
    await page.goto('/auditoria'); // "/" mostra o site público ao visitante
    await expect(page).toHaveURL(/\/entrar\?motivo=sessao/);
  });
});
