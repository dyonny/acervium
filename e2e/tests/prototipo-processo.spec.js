// Protótipo: Tela do Processo (especificação, seções 4 e 10; decisões D3 e D4).
// Volumes, peças como índice lateral, visualizador que abre na folha, verso em branco registrado,
// planta na posição original, juntada como volume novo e permissão com 404 igual ao inexistente.
const { test, expect } = require('@playwright/test');
const { gestora, consultaProto, exigirSenha, vigiarConsole, entrar } = require('./apoio');

test.beforeAll(exigirSenha);

const posicao = (page) => page.locator('#visorPos');
async function irParaFolha(page, n) {
  await page.fill('#irFl', String(n));
  await page.getByRole('button', { name: 'Ir', exact: true }).click();
}

test('processo com volumes, peças, folhas e juntada', async ({ page }, testInfo) => {
  const erros = vigiarConsole(page);
  await entrar(page, gestora(testInfo, 5));

  await page.goto('/prototipo#processos');
  await expect(page.getByRole('link', { name: 'Processo 0123/2014' })).toBeVisible();
  await expect(page.getByRole('link', { name: 'Processo 0077/2012' })).toBeVisible(); // gestora vê sigiloso
  await page.getByRole('link', { name: 'Processo 0123/2014' }).click();

  await expect(page.getByRole('heading', { name: 'Processo 0123/2014', level: 1 })).toBeVisible();
  await expect(page.locator('[data-procvol]')).toHaveCount(3);
  await expect(page.locator('[data-procvol="3"]')).toContainText('(juntada)');
  await expect(posicao(page)).toContainText('fl. 1');
  await expect(page.locator('#metaVol tr')).toHaveCount(13);

  // Peça como índice: abre na folha inicial; a planta fica na posição original.
  await page.getByRole('button', { name: /Planta baixa da escola/ }).click();
  await expect(posicao(page)).toContainText('fl. 39');
  await expect(page.getByText('Planta inserida na posição original')).toBeVisible();
  await expect(page.getByText('600 dpi, monocromático, PNG')).toBeVisible();

  // Verso em branco registrado, sem pular a numeração.
  await irParaFolha(page, 10);
  await expect(posicao(page)).toContainText('fl. 10 ');
  await page.getByRole('button', { name: 'Próxima ›' }).click();
  await expect(posicao(page)).toContainText('fl. 10 v.');
  await expect(page.locator('#visor')).toContainText('Verso em branco');
  await page.getByRole('button', { name: 'Próxima ›' }).click();
  await expect(posicao(page)).toContainText('fl. 11');

  // Ir para uma folha de outro volume troca o volume e atualiza o endereço.
  await irParaFolha(page, 300);
  await expect(posicao(page)).toContainText('fl. 300');
  await expect(page.locator('[data-procvol="2"]')).toHaveAttribute('aria-current', 'true');
  await expect(page).toHaveURL(/#processo\/PA-0123-2014\/300$/);

  // Teclado no visualizador.
  await page.locator('#visor').focus();
  await page.keyboard.press('ArrowRight');
  await expect(posicao(page)).toContainText('fl. 300 v.'); // verso em branco da fl. 300
  await page.keyboard.press('ArrowRight');
  await expect(posicao(page)).toContainText('fl. 301');

  // Juntada cria volume novo; os certificados não mudam.
  await page.getByRole('button', { name: 'Juntar documento' }).click();
  await page.fill('#jMot', 'Termo aditivo de valor');
  await page.fill('#jFl', '4');
  await page.getByRole('button', { name: 'Criar volume de juntada' }).click();
  await expect(page.getByText('Volume 4 criado por juntada (fl. 446–449)')).toBeVisible();
  await expect(page.locator('[data-procvol="4"]')).toContainText('Aguardando digitalização');
  await expect(page.locator('[data-procvol="1"]')).toContainText('Certificado');

  // Link direto para uma folha; volume com folhas declaradas diferentes das lidas.
  await page.goto('/prototipo#processo/PA-0458-2019/22');
  await expect(posicao(page)).toContainText('fl. 22');
  await expect(page.getByText('85 de 86 folhas lidas')).toBeVisible();

  expect(erros, erros.join('\n')).toEqual([]);
});

test('sem acesso, o processo responde igual a um inexistente', async ({ page }, testInfo) => {
  const erros = vigiarConsole(page);
  await entrar(page, consultaProto(testInfo, 1));

  await page.goto('/prototipo#processos');
  await expect(page.getByRole('link', { name: /Processo \d+\/\d{4}/ })).toHaveCount(2);
  await expect(page.getByRole('link', { name: 'Processo 0077/2012' })).toHaveCount(0);

  await page.goto('/prototipo#processo/PA-0077-2012');
  await expect(page.getByRole('heading', { name: 'Processo não encontrado' })).toBeVisible();
  const semAcesso = await page.locator('#view').innerText();

  await page.goto('/prototipo#processo/PA-9999-9999');
  await expect(page.getByRole('heading', { name: 'Processo não encontrado' })).toBeVisible();
  expect(await page.locator('#view').innerText()).toBe(semAcesso);

  expect(erros, erros.join('\n')).toEqual([]);
});
