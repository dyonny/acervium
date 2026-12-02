// Páginas novas das seções 12 e 13 no navegador: leitura do QR da caixa pelo celular (/campo, item 13)
// e portal público da LAI (/transparencia, item 10). Sem erro no console.
// O fluxo completo do QR precisa de E2E_QR_CHAVE igual à ACERVIUM_QR_CHAVE do servidor e do acervo
// de demonstração semeado (caixa CX-PA-0458-2019); sem isso, só a parte de QR inválido roda.
const crypto = require('crypto');
const { test, expect } = require('@playwright/test');
const { exigirSenha, vigiarConsole, entrar, escolherCookies } = require('./apoio');

const CHAVE_QR = process.env.E2E_QR_CHAVE;

function operador(testInfo) {
  return `e2e-operador-${testInfo.project.name === 'celular' ? 2 : 1}@teste.exemplo.gov.br`;
}

// Mesmo formato de App\Support\QrAssinado: acv1.<json base64url>.<16 hex do HMAC-SHA256>.
function qrAssinado(payload, chave) {
  const json = JSON.stringify(payload);
  const b64 = Buffer.from(json, 'utf8').toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  return `acv1.${b64}.${crypto.createHmac('sha256', chave).update(json).digest('hex').slice(0, 16)}`;
}

test.beforeAll(() => exigirSenha());

test('portal da transparência abre sem login e sem erro', async ({ page }) => {
  const erros = vigiarConsole(page);
  await escolherCookies(page);
  await page.goto('/transparencia');
  await expect(page.getByRole('heading', { level: 1, name: 'Portal da transparência do arquivo' })).toBeVisible();
  await expect(page.getByText('Demonstração – dados fictícios')).toBeVisible();
  await page.getByLabel('Buscar por assunto ou número do processo').fill('assunto-que-nao-existe');
  await page.getByRole('button', { name: 'Buscar' }).click();
  await expect(page.getByText('Nenhum documento publicado para essa busca.')).toBeVisible();
  const largura = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  expect(largura).toBeLessThanOrEqual(0);
  expect(erros).toEqual([]);
});

test('leitura de caixa: QR forjado é recusado e QR assinado mostra a caixa', async ({ page }, testInfo) => {
  const erros = vigiarConsole(page);
  await entrar(page, operador(testInfo));
  await page.goto('/campo');
  await expect(page.getByRole('heading', { level: 1, name: 'Leitura de caixa' })).toBeVisible();

  await page.getByLabel('Código do QR').fill('acv1.eyJ0IjoiY3giLCJpZCI6IlgifQ.0000000000000000');
  await page.getByRole('button', { name: 'Consultar' }).click();
  await expect(page.locator('#mensagem')).toContainText('QR inválido');
  await expect(page.locator('#caixa')).toBeHidden();

  // A resposta 422 do QR forjado aparece no console como recurso que falhou; é esperada.
  const semEsperados = () => erros.filter((e) => !e.includes('422'));
  if (!CHAVE_QR) {
    testInfo.annotations.push({ type: 'parcial', description: 'Sem E2E_QR_CHAVE: fluxo do QR válido não testado.' });
    expect(semEsperados()).toEqual([]);
    return;
  }
  await page.getByLabel('Código do QR').fill(qrAssinado({ t: 'cx', id: 'CX-PA-0458-2019' }, CHAVE_QR));
  await page.getByRole('button', { name: 'Consultar' }).click();
  const titulo = page.getByRole('heading', { name: 'Caixa CX-PA-0458-2019' });
  await expect(titulo).toBeVisible();
  await expect(titulo).toBeFocused();
  await expect(page.locator('#caixa-endereco')).toContainText('Arquivo Público Municipal');

  // Ida e volta para deixar a caixa como estava (o teste roda nos dois projetos).
  await page.getByRole('button', { name: 'Saída para digitalização' }).click();
  await expect(page.locator('#caixa-situacao')).toHaveText('Em digitalização');
  await page.getByRole('button', { name: 'Retorno ao arquivo' }).click();
  await expect(page.locator('#caixa-situacao')).toHaveText('No arquivo');
  await expect(page.locator('#mensagem')).toContainText('Movimentação registrada: Retorno ao arquivo.');
  expect(semEsperados()).toEqual([]);
});
