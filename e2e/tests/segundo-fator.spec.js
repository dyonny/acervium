// Segundo fator das prefeituras (aplicativo autenticador): a gestora sem autenticador cadastra pelo QR na primeira
// entrada, guarda os códigos de recuperação e, na entrada seguinte, o sistema pede o código.
// Contas: e2e-cadastro-2fa-1 (desktop) e -2 (celular), que o preparar-usuarios.sh sempre zera.
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { exigirSenha, vigiarConsole, totp, passarPeloCodigo } = require('./apoio');

const SENHA = process.env.E2E_SENHA;

test.beforeAll(() => exigirSenha());

test('gestora cadastra o autenticador na primeira entrada e depois o login pede o código', async ({ page }, testInfo) => {
  const erros = vigiarConsole(page);
  const email = `e2e-cadastro-2fa-${testInfo.project.name === 'celular' ? 2 : 1}@teste.exemplo.gov.br`;

  await page.goto('/entrar');
  await page.fill('#email', email);
  await page.fill('#password', SENHA);
  await page.click('button[type=submit]');

  // Perfil obrigado e sem autenticador: só a tela de cadastro.
  await expect(page).toHaveURL(/\/conta\/seguranca\/ativar$/);
  await expect(page.getByText('O seu perfil exige o segundo fator')).toBeVisible();
  await expect(page.getByRole('img', { name: /QR para cadastrar o Acervium/ })).toBeVisible();
  const axe = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
  expect(axe.violations.filter((v) => ['serious', 'critical'].includes(v.impact)).map((v) => v.id)).toEqual([]);

  await page.goto('/auditoria');
  await expect(page).toHaveURL(/\/conta\/seguranca\/ativar$/); // nada além do cadastro antes de terminar

  // Lê a chave (o caminho de quem não tem câmera) e confirma com o código.
  const segredo = (await page.locator('#chave-autenticador').textContent()).replace(/\s+/g, '');
  await page.getByLabel('Código de 6 dígitos').fill(totp(segredo));
  await page.getByRole('button', { name: 'Confirmar e ligar' }).click();

  await expect(page).toHaveURL(/\/conta\/seguranca\/codigos$/);
  await expect(page.locator('.codigos-recuperacao li')).toHaveCount(8);
  await page.getByRole('link', { name: 'Já guardei, continuar' }).click();
  await expect(page).toHaveURL(/\/$/);

  // Sai e entra de novo: agora o login pede o código do aplicativo.
  await page.getByRole('button', { name: 'Sair' }).click();
  await page.goto('/entrar');
  await page.fill('#email', email);
  await page.fill('#password', SENHA);
  await page.click('button[type=submit]');
  await expect(page).toHaveURL(/\/entrar\/codigo$/);
  await passarPeloCodigo(page, email, segredo);
  await expect(page).toHaveURL(/\/$/);
  expect(erros).toEqual([]);
});
