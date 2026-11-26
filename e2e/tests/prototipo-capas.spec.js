// Protótipo: gerador de capas e separadores com QR (especificação, seção 6).
// Capa de processo por volume com folhas declaradas, etiqueta de caixa, separadores em quantidade,
// QR com JSON assinado (HMAC) e atalho a partir do card do lote.
const { test, expect } = require('@playwright/test');
const { gestora, exigirSenha, vigiarConsole, entrar } = require('./apoio');

test.beforeAll(exigirSenha);

const folhas = (page) => page.locator('.impressao .folha-qr');

test('capas, etiquetas e separadores com QR assinado', async ({ page }, testInfo) => {
  const erros = vigiarConsole(page);
  await entrar(page, gestora(testInfo, 7));

  // Atalho do card do lote: abre a capa daquele lote.
  await page.goto('/prototipo#digitalizacao');
  await page.locator('[data-fk="capas-L-0418"]').click();
  await expect(page).toHaveURL(/#capas\/L-0418$/);
  await expect(folhas(page)).toHaveCount(1);
  await expect(folhas(page).first()).toContainText('Capa de lote L-0418');
  await expect(folhas(page).first().locator('.fq-ass')).toHaveText(/^acv1\.[A-Za-z0-9_-]+\.[0-9a-f]{16}$/);

  // Capa de processo: uma folha por volume, com folhas declaradas.
  await page.selectOption('#capaTipo', 'capa-processo');
  await page.selectOption('#capaRef', 'proc:PA-0123-2014');
  await expect(folhas(page)).toHaveCount(3);
  await expect(folhas(page).nth(0)).toContainText('Volume 1 de 3');
  await expect(folhas(page).nth(0)).toContainText('Folhas declaradas: 230 (fl. 1 a 230)');
  await expect(folhas(page).locator('svg.qr')).toHaveCount(3);

  // Etiqueta de caixa com endereço físico.
  await page.selectOption('#capaTipo', 'etiqueta');
  await expect(folhas(page).first()).toContainText(/CX-A\d{3}-ROS/);
  await expect(folhas(page).first()).toContainText('Estante A');

  // Separadores em quantidade.
  await page.selectOption('#capaTipo', 'sep-doc');
  await page.fill('#capaQtd', '3');
  await page.locator('#capaQtd').press('Tab');
  await expect(folhas(page)).toHaveCount(3);
  await expect(page.getByRole('button', { name: 'Imprimir 3 folhas' })).toBeEnabled();

  // Marcador de folha fora do padrão.
  await page.selectOption('#capaTipo', 'fora-padrao');
  await page.selectOption('#capaRef', 'proc:PA-0123-2014');
  await page.fill('#capaFolha', '39');
  await page.locator('#capaFolha').press('Tab');
  await expect(folhas(page).first()).toContainText('Folha 39: Planta retirada');

  expect(erros, erros.join('\n')).toEqual([]);
});
