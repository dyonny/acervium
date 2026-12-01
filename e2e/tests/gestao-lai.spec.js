// Telas das seções 12 e 13: gestão do contrato (/gestao) e pedidos LAI (/lai). Sem erro no console.
// Precisa do acervo de demonstração semeado (volumes certificados em outubro de 2026, lotes e pedidos LAI).
// A exportação não é clicada aqui: grava arquivos no disco do servidor.
const { test, expect } = require('@playwright/test');
const { gestora, exigirSenha, vigiarConsole, entrar } = require('./apoio');

test.beforeAll(() => exigirSenha());

test('gestão do contrato: alertas, boletim de medição, produtividade e duplicatas', async ({ page }, testInfo) => {
  const erros = vigiarConsole(page);
  await entrar(page, gestora(testInfo, 10));
  await page.goto('/gestao');
  await expect(page.getByRole('heading', { level: 1, name: 'Gestão do contrato' })).toBeVisible();

  await page.getByLabel('Competência', { exact: true }).fill('2026-10');
  await page.getByRole('button', { name: 'Gerar boletim' }).click();
  await expect(page.locator('#total-medicao')).toContainText('páginas certificadas em 4 volume(s)');
  await expect(page.locator('#corpo-medicao tr')).toHaveCount(3);
  await expect(page.getByRole('link', { name: 'Baixar CSV' })).toHaveAttribute('href', /competencia=2026-10/);

  await page.getByLabel('De', { exact: true }).fill('2026-10-01');
  await page.getByLabel('Até', { exact: true }).fill('2026-10-31');
  await page.getByRole('button', { name: 'Ver produtividade' }).click();
  await expect(page.getByRole('table', { name: 'Por estação' }).locator('tbody tr')).toHaveCount(3);

  await page.getByRole('button', { name: 'Atualizar agora' }).click();
  await expect(page.locator('#aviso')).toContainText('Alertas atualizados');
  await page.getByRole('button', { name: 'Procurar duplicatas' }).click();
  await expect(page.locator('#aviso')).toContainText('possivelmente duplicadas');

  const largura = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  expect(largura).toBeLessThanOrEqual(0);
  expect(erros).toEqual([]);
});

test('pedidos LAI: registrar, prorrogar e negar com fundamentação', async ({ page }, testInfo) => {
  const erros = vigiarConsole(page);
  await entrar(page, gestora(testInfo, 10));
  await page.getByRole('link', { name: 'Pedidos LAI' }).first().click();
  await expect(page.getByRole('heading', { level: 1, name: 'Pedidos de acesso à informação' })).toBeVisible();

  const solicitante = `Cidadão fictício ${testInfo.project.name} ${Date.now()}`;
  await page.getByLabel(/^Solicitante/).fill(solicitante);
  await page.getByLabel(/^O que foi pedido/).fill('Cópia do contrato de reforma da escola municipal.');
  await page.getByRole('button', { name: 'Registrar pedido' }).click();
  await expect(page.locator('#aviso')).toContainText('registrado. Prazo:');
  const protocolo = (await page.locator('#aviso').textContent()).match(/Pedido (\S+) registrado/)[1];
  const linha = page.locator('#corpo-pedidos tr', { hasText: protocolo });
  await expect(linha).toContainText('faltam 20 dia(s)');

  await linha.getByRole('button', { name: `Prorrogar o pedido ${protocolo}` }).click();
  await expect(page.getByRole('heading', { name: `Prorrogar ${protocolo}` })).toBeFocused();
  await page.getByLabel('Justificativa da prorrogação').fill('Documento em caixa ainda não digitalizada.');
  await page.getByRole('button', { name: 'Prorrogar por 10 dias' }).click();
  await expect(linha).toContainText('faltam 30 dia(s), prorrogado');
  await expect(linha.getByRole('button', { name: `Prorrogar o pedido ${protocolo}` })).toHaveCount(0);

  await linha.getByRole('button', { name: `Responder o pedido ${protocolo}` }).click();
  await page.getByLabel('Resultado').selectOption('negado');
  await page.getByLabel(/^Resposta ao solicitante/).fill('Não.');
  await page.getByRole('button', { name: 'Registrar resposta' }).click();
  await expect(page.locator('#aviso')).toContainText('fundamentação');
  await page.getByLabel(/^Resposta ao solicitante/).fill('Informação pessoal protegida pelo art. 31 da Lei 12.527/2011.');
  await page.getByRole('button', { name: 'Registrar resposta' }).click();
  await expect(linha).toContainText('Negado');

  // A resposta 422 da negativa sem fundamentação aparece no console como recurso que falhou; é esperada.
  expect(erros.filter((e) => !e.includes('422'))).toEqual([]);
});
