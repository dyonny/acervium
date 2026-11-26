// Protótipo: busca que devolve a folha (especificação, seção 11; regra 9 da seção 10; decisão D2).
// O resultado é "Processo X, volume Y, fl. Z" e abre o processo nessa folha com o termo destacado.
// Tolera acentos e erros comuns de OCR; a permissão vale antes da busca; sem IA, não há linguagem natural.
const { test, expect } = require('@playwright/test');
const { gestora, consultaProto, exigirSenha, vigiarConsole, entrar } = require('./apoio');

test.beforeAll(exigirSenha);

async function buscar(page, termo, secretaria) {
  await page.fill('#bq', termo);
  await page.selectOption('#bSec', secretaria || '');
  await page.locator('#bForm').getByRole('button', { name: 'Buscar' }).click();
}
const resultados = (page) => page.locator('.res-folhas li');

test('resultado é a folha e abre o processo nela com o termo destacado', async ({ page }, testInfo) => {
  const erros = vigiarConsole(page);
  await entrar(page, gestora(testInfo, 6));
  await page.goto('/prototipo#busca');

  await expect(page.getByRole('heading', { name: 'Busca', level: 1 })).toBeVisible();
  await expect(page.getByText('módulo opcional de IA, desligado para este órgão')).toBeVisible();
  await expect(page.getByText('Busca com IA')).toHaveCount(0);

  // Sem acento: "medicoes" acha "Medições".
  await buscar(page, 'medicoes obra');
  await expect(page.locator('#hFolhas')).toContainText('mostrando as 50 primeiras');
  const primeiro = resultados(page).first();
  await expect(primeiro.getByRole('link')).toHaveText('Processo 0123/2014, volume 2, fl. 301');
  await expect(primeiro.locator('mark').first()).toHaveText('Medições');

  // Abre o processo na folha, com o termo destacado no texto do OCR.
  await primeiro.getByRole('link').click();
  await expect(page).toHaveURL(/#processo\/PA-0123-2014\/301$/);
  await expect(page.locator('#visorPos')).toContainText('fl. 301');
  await expect(page.locator('#termoAtivo')).toContainText('medicoes obra');
  await expect(page.locator('#ocrTexto mark').first()).toHaveText('Medições');

  // Erro comum de OCR: "C0ntrato" (zero no lugar do o) também é encontrado.
  await page.goto('/prototipo#busca');
  await buscar(page, 'contrato 14/2014');
  const fl242 = resultados(page).filter({ hasText: 'Processo 0123/2014, volume 2, fl. 242' });
  await expect(fl242).toHaveCount(1);
  await expect(fl242.locator('mark').first()).toHaveText('C0ntrato');

  // Filtro de metadado: só a secretaria escolhida.
  await buscar(page, 'contrato', 'Secretaria Municipal de Finanças e Tributação');
  await expect(resultados(page).first()).toContainText('Processo 0310/2017');
  await expect(resultados(page).filter({ hasText: 'Processo 0123/2014' })).toHaveCount(0);

  expect(erros, erros.join('\n')).toEqual([]);
});

test('a busca não devolve folhas de processo que o perfil não pode abrir', async ({ page }, testInfo) => {
  const erros = vigiarConsole(page);
  await entrar(page, consultaProto(testInfo, 2));
  await page.goto('/prototipo#busca');

  await buscar(page, 'disciplinar');
  await expect(page.getByText('Nenhuma folha com "disciplinar"')).toBeVisible();
  await expect(resultados(page)).toHaveCount(0);

  expect(erros, erros.join('\n')).toEqual([]);
});
