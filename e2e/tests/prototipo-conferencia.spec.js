// Protótipo: fila de conferência (especificação, seção 7, passos 6 a 10; seção 10, regra 5).
// Folhas declaradas × lidas bloqueiam a aprovação até alguém justificar; Enter confirma cada campo;
// aprovação e certificação (com reautenticação) tiram o volume da fila.
const { test, expect } = require('@playwright/test');
const { gestora, exigirSenha, vigiarConsole, entrar } = require('./apoio');

test.beforeAll(exigirSenha);

test('contagem bloqueia até justificar; Enter confirma; aprovar e certificar', async ({ page }, testInfo) => {
  const erros = vigiarConsole(page);
  await entrar(page, gestora(testInfo, 8));
  await page.goto('/prototipo#conferencia');

  const fila = page.locator('[data-conf]');
  await expect(fila).toHaveCount(2);
  await page.locator('[data-conf="PA-0458-2019|1"]').click();
  await expect(page.locator('#cfDec')).toHaveText('86');
  await expect(page.locator('#cfLid')).toHaveText('85');
  await expect(page.locator('#cfDif')).toHaveText('1');
  await expect(page.getByText('Certificação bloqueada:')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Aprovar volume' })).toBeDisabled();

  // Justificativa curta é recusada; a completa libera a contagem.
  await page.fill('#jusTx', 'curta');
  await page.getByRole('button', { name: 'Registrar justificativa' }).click();
  await expect(page.getByText('pelo menos 10 caracteres')).toBeVisible();
  await page.fill('#jusTx', 'A folha 86 está em branco no papel e não foi escaneada.');
  await page.getByRole('button', { name: 'Registrar justificativa' }).click();
  await expect(page.locator('#cfJust')).toContainText('Diferença justificada');

  // Campos abaixo do limite vêm marcados para conferir; ainda falta confirmar.
  await expect(page.locator('.conf-campos .tag.warn', { hasText: 'Conferir' })).toHaveCount(2);
  await expect(page.locator('#cfBloq')).toContainText('Confirme 6 campos');

  // Corrige um campo e confirma todos com Enter, um por um.
  await page.fill('#cf-data', '12/03/2019');
  const campos = ['titulo', 'assunto', 'autor', 'interessado', 'data', 'tipo'];
  await page.locator('#cf-titulo').focus();
  for (let i = 0; i < campos.length; i++) await page.keyboard.press('Enter');
  await expect(page.locator('.conf-campos', { hasText: '✓ Confirmado' }).locator('text=✓ Confirmado')).toHaveCount(6);
  await expect(page.locator('#cf-data')).toHaveValue('12/03/2019');

  await page.getByRole('button', { name: 'Aprovar volume' }).click();
  await expect(page.getByText('Aprovado, aguarda certificação').first()).toBeVisible();

  // Certificação pede reautenticação.
  await page.getByRole('button', { name: 'Certificar volume (ICP-Brasil)' }).click();
  await page.fill('#rac', '123456');
  await page.locator('#rac').press('Enter');
  await expect(page.getByText(/Volume 1 do processo 0458\/2019 certificado/)).toBeVisible();
  await expect(fila).toHaveCount(1);

  expect(erros, erros.join('\n')).toEqual([]);
});
