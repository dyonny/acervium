// Protótipo: botão Capturar com os três modos de entrada (especificação, seção 5).
// Novo lote escolhe o modo de separação na abertura (IA desabilitada com o módulo desligado);
// Novo processo declara folhas por volume; Novo documento sugere tipo e destino pelas regras.
const { test, expect } = require('@playwright/test');
const { gestora, exigirSenha, vigiarConsole, entrar } = require('./apoio');

test.beforeAll(exigirSenha);

const coluna = (page, etapa) => page.locator(`section[aria-labelledby="col-${etapa}"]`);

async function abrirCapturar(page, modo) {
  await page.getByRole('button', { name: 'Capturar', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Capturar' })).toBeVisible();
  await page.locator(`[data-capmodo="${modo}"]`).click();
}

test('Novo lote e Novo processo pelo botão Capturar', async ({ page }, testInfo) => {
  const erros = vigiarConsole(page);
  await entrar(page, gestora(testInfo, 3));
  await page.goto('/prototipo#digitalizacao');

  // O quadro tem a etapa OCR (D2) e não tem mais "Leitura e IA".
  await expect(page.locator('#col-ocr')).toHaveText(/OCR/);
  await expect(page.getByText('Leitura e IA')).toHaveCount(0);

  // Os três modos aparecem no Capturar.
  await page.getByRole('button', { name: 'Capturar', exact: true }).click();
  for (const nome of ['Novo lote', 'Novo processo', 'Novo documento']) {
    await expect(page.locator('.modo-cap', { hasText: nome })).toBeVisible();
  }
  await page.locator('[data-capmodo="lote"]').click();

  // Modo IA desabilitado, com a explicação; separadores marcado.
  await expect(page.getByRole('radio', { name: /Com separadores QR/ })).toBeChecked();
  await expect(page.getByRole('radio', { name: /Organizado pela IA/ })).toBeDisabled();
  await expect(page.locator('#lSepIa')).toContainText('o módulo de IA está desligado');
  // A caixa é origem física, não destino no acervo.
  await expect(page.getByText('Caixa no acervo')).toHaveCount(0);

  await page.fill('#lCx', 'CX-A014-ROS');
  await page.selectOption('#cSec', 'Secretaria Municipal de Finanças e Tributação');
  await page.selectOption('#cCls', { label: '030.2 Contratos e convênios (Contrato)' });
  await page.fill('#lDe', '2019');
  await page.fill('#lAte', '2017');
  await page.locator('input[name=lo][value=arquivo]').check();
  await page.getByRole('button', { name: 'Abrir lote' }).click();
  await expect(page.getByText('O ano final não pode ser anterior ao inicial.')).toBeVisible();

  await page.fill('#lAte', '2021');
  await expect(page.locator('#cDest')).toContainText('030.2 Contratos e convênios');
  await page.getByRole('button', { name: 'Abrir lote' }).click();
  await expect(page.getByText(/Lote L-\d+ aberto em Preparação, com separadores qr/)).toBeVisible();
  const lote = coluna(page, 'preparacao').locator('.card', { hasText: 'CX-A014-ROS' });
  await expect(lote).toContainText('SEFIN › 030.2 · 2019–2021');
  await expect(lote).toContainText('Com separadores QR');

  // Novo processo com dois volumes e folhas declaradas.
  await abrirCapturar(page, 'processo');
  await page.fill('#pNum', '0123/2014');
  await page.fill('#pInt', 'Maria Fictícia de Souza');
  await page.fill('#pAss', 'Reforma da escola municipal');
  await page.fill('#pVol', '2');
  await page.fill('#pV1', '230');
  await page.fill('#pV2', '200');
  await page.locator('input[name=lo][value=arquivo]').check();
  await page.getByRole('button', { name: 'Abrir processo' }).click();
  await expect(page.getByText('Processo 0123/2014 aberto com 2 volumes e 430 folhas declaradas.', { exact: false })).toBeVisible();
  await expect(coluna(page, 'preparacao').locator('.card', { hasText: 'Processo 0123/2014' })).toContainText('2 vol. · 430 fl. declaradas');

  expect(erros, erros.join('\n')).toEqual([]);
});

test('Novo documento sugere tipo, série e ano pelas regras do órgão', async ({ page }, testInfo) => {
  const erros = vigiarConsole(page);
  await entrar(page, gestora(testInfo, 4));
  await page.goto('/prototipo#digitalizacao');
  await abrirCapturar(page, 'documento');

  await page.setInputFiles('#dArq', {
    name: 'contrato-041-2017.pdf',
    mimeType: 'application/pdf',
    buffer: Buffer.from('%PDF-1.4\n%%EOF\n'),
  });
  await expect(page.locator('#dSug')).toContainText('Sugestão pelas regras do órgão');
  await expect(page.locator('#dSug')).toContainText('Contrato');
  await expect(page.locator('#cCls option:checked')).toHaveText(/^030\.2/);
  await expect(page.locator('#dAno')).toHaveValue('2017');
  await expect(page.locator('#dTit')).toHaveValue('contrato 041 2017');

  await page.getByRole('button', { name: 'Confirmar e enviar' }).click();
  await expect(page.getByText(/Documento D-\d+ recebido e enviado para OCR/)).toBeVisible();
  await expect(coluna(page, 'ocr').locator('.card', { hasText: 'contrato 041 2017' })).toContainText('documento avulso');

  expect(erros, erros.join('\n')).toEqual([]);
});
