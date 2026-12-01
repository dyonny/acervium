// Ajustes de visual e de comportamento pedidos na revisão das telas:
// - Gestão e Pedidos LAI usam a largura do conteúdo, como a Auditoria (não a caixa estreita do login);
// - Usuários: Editar e Enviar link de senha como ícones lado a lado, com nome acessível;
// - Protótipo: menu Acervo com Acervo e Acervo físico; Processos é aba dentro do Acervo;
// - Protótipo: a tela cheia do Acervo continua ao abrir o documento e ao voltar.
const { test, expect } = require('@playwright/test');
const { gestora, exigirSenha, vigiarConsole, entrar } = require('./apoio');

const ADMIN = process.env.E2E_EMAIL_ADMIN || 'e2e-admin@teste.exemplo.gov.br';

test.beforeAll(() => exigirSenha());

test('Gestão e LAI na largura do conteúdo; Usuários com ícones lado a lado', async ({ page }, testInfo) => {
  test.skip(testInfo.project.name === 'celular', 'Largura e ícones conferidos no computador; no celular a casca já ocupa a tela.');
  await entrar(page, ADMIN);
  for (const rota of ['/gestao', '/lai']) {
    await page.goto(rota);
    // Área útil do conteúdo: largura do main sem a margem interna (padding) da moldura.
    const util = await page.locator('main').evaluate((m) => {
      const s = getComputedStyle(m);
      return m.clientWidth - parseFloat(s.paddingLeft) - parseFloat(s.paddingRight);
    });
    const bloco = await page.locator('.painel').first().boundingBox();
    expect(bloco.width, `${rota}: o bloco ocupa a largura do conteúdo`).toBeGreaterThan(util * 0.95);
  }

  await page.goto('/usuarios');
  const linha = page.locator('tbody tr').first();
  const editar = linha.getByRole('link', { name: /^Editar / });
  const link = linha.getByRole('button', { name: /^Enviar link de senha para / });
  await expect(editar).toBeVisible();
  await expect(link).toBeVisible();
  await expect(editar).toHaveAttribute('title', 'Editar');
  const a = await editar.boundingBox();
  const b = await link.boundingBox();
  expect(Math.abs(a.y - b.y), 'os dois ícones ficam na mesma linha').toBeLessThan(4);
  expect(b.x).toBeGreaterThan(a.x);
});

test('celular: Usuários e protótipo sem rolagem horizontal', async ({ page }, testInfo) => {
  test.skip(testInfo.project.name !== 'celular', 'Só no celular.');
  const erros = vigiarConsole(page);
  await entrar(page, ADMIN);
  // Usuários: o texto oculto dos ícones (.sr, absoluto) escapava da tabela rolável.
  // Protótipo: a aba de ocultar o menu ficava 13px para fora da tela.
  for (const rota of ['/usuarios', '/prototipo']) {
    await page.goto(rota);
    // 'load' e não 'networkidle': o servidor de teste (php -S) atende um pedido por vez e às vezes a rede
    // não fica parada em 30s. No 'load' os scripts que montam a tela já rodaram.
    await page.waitForLoadState('load');
    const sobra = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(sobra, `${rota}: sem rolagem horizontal`).toBeLessThanOrEqual(0);
  }
  expect(erros).toEqual([]);
});

test('protótipo: menu Acervo, abas Documentos e Processos, e tela cheia mantida ao abrir o documento', async ({ page }, testInfo) => {
  const erros = vigiarConsole(page);
  await entrar(page, gestora(testInfo, 10));
  await page.goto('/prototipo#acervo');
  const nomes = await page.locator('#nav a').evaluateAll((as) => as.map((a) => a.textContent.trim()));
  const i = nomes.indexOf('Acervo');
  expect(nomes.slice(i, i + 2)).toEqual(['Acervo', 'Acervo físico']);
  expect(nomes).not.toContain('Processos');

  // Abas dentro do Acervo: Documentos e Processos; o menu continua marcando Acervo.
  const abas = page.getByRole('navigation', { name: 'O que ver no acervo' });
  await expect(abas.getByRole('link', { name: 'Documentos' })).toHaveAttribute('aria-current', 'page');
  await abas.getByRole('link', { name: 'Processos' }).click();
  await expect(page).toHaveURL(/#processos$/);
  await expect(abas.getByRole('link', { name: 'Processos' })).toHaveAttribute('aria-current', 'page');
  await expect(page.locator('#nav a[aria-current="page"]')).toHaveText('Acervo');
  await expect(page.getByRole('table')).toContainText('processo');
  await abas.getByRole('link', { name: 'Documentos' }).click();
  await expect(page).toHaveURL(/#acervo$/);

  await page.getByRole('button', { name: 'Tela cheia' }).click();
  await expect.poll(() => page.evaluate(() => document.fullscreenElement && document.fullscreenElement.id)).toBe('view');
  await expect(page.getByRole('button', { name: 'Sair da tela cheia' })).toBeVisible();

  // Computador: escolhe na lista e clica em Abrir documento na prévia. Celular (sem prévia): Enter no item.
  const item = page.getByRole('listbox', { name: /^Documentos/ }).getByRole('option').first();
  await item.click();
  if (testInfo.project.name === 'celular') await item.press('Enter');
  else await page.getByRole('button', { name: 'Abrir documento' }).click();
  await expect(page).toHaveURL(/#documento$/);
  await expect(page.getByRole('button', { name: 'Verificar autenticidade' })).toBeVisible();
  expect(await page.evaluate(() => document.fullscreenElement && document.fullscreenElement.id), 'continua em tela cheia no documento').toBe('view');

  await page.getByRole('link', { name: 'Voltar ao acervo' }).click();
  expect(await page.evaluate(() => document.fullscreenElement && document.fullscreenElement.id), 'continua em tela cheia ao voltar').toBe('view');
  await page.getByRole('button', { name: 'Sair da tela cheia' }).click();
  await expect.poll(() => page.evaluate(() => document.fullscreenElement)).toBeNull();
  await expect(page.getByRole('button', { name: 'Tela cheia' })).toBeVisible();
  expect(erros).toEqual([]);
});
