// Protótipo: Configurações › Organização do acervo (especificação, seção 3.1 e 3.2; decisão D1).
// O híbrido vem marcado; trocar o modelo muda a navegação do Acervo sem mover nenhum documento.
// Precisa dos usuários de teste criados por e2e/preparar-usuarios.sh (variável E2E_SENHA).
const { test, expect } = require('@playwright/test');

const SENHA = process.env.E2E_SENHA;
// Uma gestora por teste e projeto (ver e2e/preparar-usuarios.sh): o login aceita 5 tentativas por minuto por e-mail.
function gestora(testInfo, n) {
  const base = testInfo.project.name === 'celular' ? 2 : 0;
  return `e2e-gestora-${base + n}@teste.exemplo.gov.br`;
}

test.beforeAll(() => {
  if (!SENHA) throw new Error('Defina E2E_SENHA (a mesma usada em e2e/preparar-usuarios.sh).');
});

// Falha o teste se a página registrar erro no console ou exceção não tratada.
function vigiarConsole(page) {
  const erros = [];
  page.on('console', (m) => { if (m.type() === 'error') erros.push(m.text()); });
  page.on('pageerror', (e) => erros.push(e.message));
  return erros;
}

async function entrar(page, email) {
  await page.goto('/entrar');
  await page.fill('#email', email);
  await page.fill('#password', SENHA);
  await page.click('button[type=submit]');
  await expect(page).toHaveURL(/\/$/);
}

async function abrirAcervo(page) {
  await page.goto('/prototipo#acervo');
  // O Acervo carrega a lista com um pequeno atraso simulado.
  await expect(page.locator('#side')).toBeAttached();
}

async function salvarModelo(page, rotulo) {
  await page.goto('/prototipo#configuracoes');
  await page.getByRole('tab', { name: 'Organização do acervo' }).click();
  await page.getByRole('radio', { name: new RegExp(rotulo) }).check();
  await page.getByRole('button', { name: 'Salvar organização' }).click();
  await expect(page.getByText('Nenhum arquivo foi movido')).toBeVisible();
}

test('organização do acervo: híbrido padrão, ordem das pastas e troca de modelo', async ({ page }, testInfo) => {
  const erros = vigiarConsole(page);
  await entrar(page, gestora(testInfo, 1));

  // Configurações abre na aba de organização, com o híbrido marcado e a ordem editável.
  await page.goto('/prototipo#configuracoes');
  await expect(page.getByRole('tab', { name: 'Organização do acervo' })).toHaveAttribute('aria-selected', 'true');
  await expect(page.getByRole('radio', { name: /Híbrido/ })).toBeChecked();
  await expect(page.getByText('Trocar de modelo não move nenhum arquivo.')).toBeVisible();
  await expect(page.locator('#orgPrev')).toHaveText('Caminho no Acervo: Acervo › Secretaria › Série › Ano › Processo');

  // Reordenar: Ano sobe para o segundo nível.
  await page.getByRole('button', { name: 'Subir Ano' }).click();
  await expect(page.locator('#orgPrev')).toHaveText('Caminho no Acervo: Acervo › Secretaria › Ano › Série › Processo');
  await page.getByRole('button', { name: 'Salvar organização' }).click();
  await expect(page.getByText('Organização salva: Híbrido. Nenhum arquivo foi movido.')).toBeVisible();

  // O Acervo segue a ordem nova, com filtros e visões salvas.
  await abrirAcervo(page);
  await expect(page.locator('#hOrg')).toContainText('Pastas virtuais · Secretaria › Ano › Série');
  await expect(page.locator('#hTipo')).toBeAttached();
  await expect(page.getByRole('group', { name: 'Visões salvas' })).toBeVisible();
  // A caixa não é nível do acervo (D3).
  await expect(page.locator('#side [data-cx]')).toHaveCount(0);

  // Por pastas: árvore fixa, sem filtros nem visões salvas.
  await salvarModelo(page, 'Por pastas');
  await abrirAcervo(page);
  await expect(page.locator('#hOrg')).toContainText('Pastas · Secretaria › Série › Ano');
  await expect(page.locator('#hTipo')).toHaveCount(0);
  await expect(page.getByRole('group', { name: 'Visões salvas' })).toBeHidden();

  // Por metadados: sem árvore; filtros de secretaria e série.
  await salvarModelo(page, 'Por metadados');
  await abrirAcervo(page);
  await expect(page.locator('#hOrg')).toHaveCount(0);
  await expect(page.locator('#hSec')).toHaveText('Secretaria');
  await expect(page.locator('#hCls')).toHaveText('Série');
  await expect(page.locator('#hTipo')).toBeAttached();

  // A mudança de configuração fica na trilha de auditoria.
  await page.goto('/prototipo#auditoria');
  await expect(page.getByText(/Organização do acervo: Por pastas .* → Por metadados/)).toBeVisible();

  expect(erros, erros.join('\n')).toEqual([]);
});

test('na árvore híbrida, escolher uma secretaria abre o próximo nível e filtra a lista', async ({ page }, testInfo) => {
  const erros = vigiarConsole(page);
  await entrar(page, gestora(testInfo, 2));
  await abrirAcervo(page);

  const arvore = page.locator('#side .arvore');
  const primeira = arvore.locator('[data-tn^="0|"]').first();
  await expect(primeira).toBeAttached();
  const total = await page.locator('#crumbs b').first().innerText();

  if (!(await primeira.isVisible())) await page.locator('#ftog').click(); // celular: painel recolhido
  await primeira.click();
  await expect(primeira).toHaveAttribute('aria-expanded', 'true');
  await expect(arvore.locator('[data-tn^="1|"]').first()).toBeVisible();
  await expect(page.locator('#crumbs b').first()).not.toHaveText(total);

  expect(erros, erros.join('\n')).toEqual([]);
});
