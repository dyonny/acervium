// Protótipo: Configurações › OCR e IA (decisão D2; especificação, seções 3.7 a 3.9 e 8).
// OCRmyPDF + Tesseract é o motor obrigatório; os módulos de IA vêm desligados e só ligam com confirmação;
// o modo "Organizado pela IA" do Novo Lote depende do módulo; sigilosos e saúde nunca saem do servidor.
const { test, expect } = require('@playwright/test');
const { gestora, exigirSenha, vigiarConsole, entrar } = require('./apoio');

test.beforeAll(exigirSenha);

async function abrirAbaOcr(page) {
  await page.goto('/prototipo#configuracoes');
  await page.getByRole('tab', { name: 'OCR e IA' }).click();
}

test('OCR obrigatório, IA opcional desligada e limite de confiança', async ({ page }, testInfo) => {
  const erros = vigiarConsole(page);
  await entrar(page, gestora(testInfo, 9));
  await abrirAbaOcr(page);

  await expect(page.getByText('OCRmyPDF + Tesseract, português (modelo tessdata_best)')).toBeVisible();
  await expect(page.getByText('Ativo e obrigatório')).toBeVisible();
  await expect(page.locator('#ocrCmd')).toContainText('--optimize 1');
  for (const k of ['paddle', 'api', 'img']) await expect(page.locator(`[data-mod="${k}"]`)).not.toBeChecked();
  await expect(page.getByRole('checkbox', { name: 'Documentos sigilosos (sempre)' })).toBeChecked();
  await expect(page.getByRole('checkbox', { name: 'Documentos sigilosos (sempre)' })).toBeDisabled();
  await expect(page.getByRole('checkbox', { name: 'Dados de saúde (sempre)' })).toBeDisabled();

  // Sem o módulo, o modo IA do Novo Lote fica desabilitado.
  await page.goto('/prototipo#digitalizacao');
  await page.getByRole('button', { name: 'Capturar', exact: true }).click();
  await page.locator('[data-capmodo="lote"]').click();
  await expect(page.getByRole('radio', { name: /Organizado pela IA/ })).toBeDisabled();
  await page.getByRole('button', { name: 'Cancelar' }).click();

  // Ligar o módulo de classificação pede confirmação e explica o que sai do servidor.
  await abrirAbaOcr(page);
  await page.locator('[data-mod="api"]').click(); // só marca depois da confirmação
  await expect(page.locator('dialog').getByText('só texto', { exact: false })).toBeVisible();
  await page.getByRole('button', { name: 'Ligar módulo' }).click();
  await expect(page.locator('[data-mod="api"]')).toBeChecked();

  await page.goto('/prototipo#digitalizacao');
  await page.getByRole('button', { name: 'Capturar', exact: true }).click();
  await page.locator('[data-capmodo="lote"]').click();
  await expect(page.getByRole('radio', { name: /Organizado pela IA/ })).toBeEnabled();
  await page.getByRole('button', { name: 'Cancelar' }).click();

  // Desliga de novo e ajusta o limite de confiança, que a conferência passa a usar.
  await abrirAbaOcr(page);
  await page.locator('[data-mod="api"]').uncheck();
  await expect(page.locator('[data-mod="api"]')).not.toBeChecked();
  await page.locator('#limConf').evaluate((el) => { el.value = '90'; el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); });
  await expect(page.getByText('Limite de confiança: 90%.')).toBeVisible();
  await page.goto('/prototipo#conferencia');
  await expect(page.getByText('Abaixo de 90% de confiança')).toBeVisible();

  // As mudanças ficam na auditoria.
  await page.goto('/prototipo#auditoria');
  await expect(page.getByText(/Módulo de IA "Classificação e extração de metadados por API" ligado/)).toBeVisible();
  await expect(page.getByText('Limite de confiança: 90%', { exact: true })).toBeVisible();

  expect(erros, erros.join('\n')).toEqual([]);
});
