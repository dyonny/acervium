// Site público (landing) em "/", visto por quem não está conectado.
// Larguras 1366, 768 e 390: sem rolagem lateral e sem blocos sobrepostos; busca de demonstração, chips,
// âncoras do menu, formulário de proposta, teclado com foco visível e axe sem problemas sérios ou críticos.
// Os testes rodam só no projeto "desktop" e trocam a largura eles mesmos (as três larguras pedidas).
// O envio real do formulário conta no limite de 5 por hora por IP; preparar-usuarios.sh zera esse limite.
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { vigiarConsole, escolherCookies } = require('./apoio');

const LARGURAS = [1366, 768, 390];
const SECOES = ['como-funciona', 'organizacao', 'seguranca-juridica', 'contratacao', 'perguntas', 'contato'];

test.beforeEach(async ({ page }, testInfo) => {
  test.skip(testInfo.project.name !== 'desktop', 'O próprio teste passa pelas três larguras.');
  // Escolha já feita: o aviso de cookies não aparece (ele tem os testes próprios no fim deste arquivo).
  if (!testInfo.title.startsWith('aviso de cookies')) await escolherCookies(page, 'nao');
});

// Pares de blocos que não podem se sobrepor (cada grupo: irmãos lado a lado ou empilhados).
async function sobreposicoes(page) {
  return page.evaluate(() => {
    const grupos = [
      ['.top .brand', '.top nav', '.top .acoes'],
      ['.top .acoes > *'],
      ['.hero .wrap > *'],
      ['.deliver li'], ['.flow li'], ['.org-grid > *'], ['.modes > *'], ['.law-list > div'], ['.offer > div'],
      ['.pilot > *'], ['.contact-grid > *'], ['.cform > :not(.armadilha):not(input)'], ['footer .wrap > *'],
    ];
    const visivel = (el) => { const r = el.getBoundingClientRect(); return r.width > 0 && r.height > 0 && getComputedStyle(el).visibility !== 'hidden'; };
    const achados = [];
    for (const grupo of grupos) {
      const els = grupo.flatMap((sel) => [...document.querySelectorAll(sel)]).filter(visivel);
      for (let i = 0; i < els.length; i++) {
        for (let j = i + 1; j < els.length; j++) {
          const a = els[i].getBoundingClientRect(), b = els[j].getBoundingClientRect();
          const x = Math.min(a.right, b.right) - Math.max(a.left, b.left);
          const y = Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top);
          if (x > 1 && y > 1) achados.push(`${grupo.join(' | ')}: ${els[i].className || els[i].tagName} × ${els[j].className || els[j].tagName}`);
        }
      }
    }
    return achados;
  });
}

test('nas três larguras: sem rolagem lateral, sem sobreposição e captura da página', async ({ page }, testInfo) => {
  const erros = vigiarConsole(page);
  for (const largura of LARGURAS) {
    await page.setViewportSize({ width: largura, height: 900 });
    await page.goto('/');
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('O arquivo da prefeitura, encontrado em segundos.');
    await page.evaluate(() => document.fonts.ready);

    const sobra = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(sobra, `${largura}px: sem rolagem horizontal`).toBeLessThanOrEqual(0);
    expect(await sobreposicoes(page), `${largura}px: blocos sobrepostos`).toEqual([]);
    // Botões do topo numa linha só (em 390px o "Pedir proposta" chegou a quebrar).
    const alturaBotao = await page.locator('.top .btn-main').evaluate((b) => b.getBoundingClientRect().height);
    expect(alturaBotao, `${largura}px: botão do topo em uma linha`).toBeLessThan(48);

    await page.screenshot({ path: testInfo.outputPath(`site-${largura}.png`), fullPage: true });
  }
  expect(erros).toEqual([]);
});

test('busca de demonstração filtra, destaca e os chips trocam a busca', async ({ page }) => {
  const erros = vigiarConsole(page);
  for (const largura of LARGURAS) {
    await page.setViewportSize({ width: largura, height: 900 });
    await page.goto('/');
    const resultados = page.locator('#results li:not(.empty)');

    await expect(page.locator('#q')).toHaveValue('merenda escolar');
    await expect(resultados).toHaveCount(2);
    await expect(page.locator('#meta')).toContainText('2 documentos encontrados');
    await expect(resultados.first().locator('mark').first()).toHaveText(/merenda/i);

    await page.fill('#q', 'convenio'); // sem acento também encontra os dois convênios
    await expect(resultados).toHaveCount(2);
    await expect(resultados.first().locator('mark').first()).toHaveText(/convênio/i);

    await page.fill('#q', 'xyzzy');
    await expect(resultados).toHaveCount(0);
    await expect(page.locator('#results .empty')).toContainText('Nada com esses termos');

    await page.getByRole('button', { name: 'licença ambiental' }).click();
    await expect(page.locator('#q')).toHaveValue('licença ambiental');
    await expect(page.locator('#q')).toBeFocused();
    await expect(resultados).toHaveCount(2);
    for (const titulo of await resultados.locator('.title').allTextContents()) expect(titulo).toMatch(/Licença ambiental/);

    await page.getByRole('button', { name: 'pavimentação' }).click();
    await expect(resultados).toHaveCount(2);
  }
  expect(erros).toEqual([]);
});

test('menu: cada âncora leva à sua seção, logo abaixo do topo fixo', async ({ page }) => {
  const erros = vigiarConsole(page);
  await page.setViewportSize({ width: 1366, height: 900 });
  await page.emulateMedia({ reducedMotion: 'reduce' }); // rolagem sem animação: a posição final é medida na hora
  await page.goto('/');
  const alturaTopo = await page.locator('.top').evaluate((t) => t.getBoundingClientRect().height);
  for (const id of SECOES.filter((s) => s !== 'contato')) {
    await page.locator(`.top nav a[href="#${id}"]`).click();
    await expect(page).toHaveURL(new RegExp(`#${id}$`));
    // A seção para logo abaixo do topo fixo (scroll-padding-top), sem ficar escondida atrás dele.
    await expect.poll(() => page.locator(`#${id}`).evaluate((s) => Math.round(s.getBoundingClientRect().top)), { message: `#${id} logo abaixo do topo` })
      .toBeGreaterThanOrEqual(Math.floor(alturaTopo) - 1);
    await expect.poll(() => page.locator(`#${id}`).evaluate((s) => Math.round(s.getBoundingClientRect().top))).toBeLessThan(alturaTopo + 40);
  }
  // "Pedir proposta" (topo) leva ao formulário; "Entrar" leva ao login.
  await page.locator('.top .btn-main').click();
  await expect(page).toHaveURL(/#contato$/);
  await expect(page.locator('#cform')).toBeInViewport();
  await page.locator('.top').getByRole('link', { name: 'Entrar' }).click();
  await expect(page).toHaveURL(/\/entrar$/);
  expect(erros).toEqual([]);
});

test('formulário: erros por campo e confirmação sem recarregar', async ({ page }, testInfo) => {
  const erros = vigiarConsole(page);
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/#contato');
  const status = page.locator('#cform-status');

  await page.getByRole('button', { name: 'Enviar pedido de proposta' }).click();
  await expect(status).toHaveText('Confira os campos destacados.');
  await expect(page.locator('#f-nome')).toBeFocused();
  await expect(page.locator('#f-nome')).toHaveAttribute('aria-invalid', 'true');
  await expect(page.locator('#erro-nome')).toHaveText('Preencha o nome.');
  await expect(page.locator('#erro-consentimento')).toBeVisible();

  await page.setViewportSize({ width: 1366, height: 900 });
  await page.getByLabel('Nome').fill('Teste E2E (fictício)');
  await page.getByLabel('Cargo').fill('Secretaria de Administração');
  await page.getByLabel('Prefeitura ou órgão').fill('Prefeitura Fictícia de Teste');
  await page.getByLabel('Estado').selectOption('PI');
  await page.getByLabel('E-mail').fill('teste.e2e@prefeitura.exemplo.gov.br');
  await page.getByLabel('Tamanho aproximado do arquivo').selectOption({ label: '100 a 500 caixas' });
  await page.getByLabel(/Concordo que o Acervium/).check();
  const urlAntes = page.url();
  // Armadilha de tempo do formulário: envio em menos de 3 s depois de abrir a página é tratado como robô (não grava).
  await page.waitForTimeout(3200);
  await page.getByRole('button', { name: 'Enviar pedido de proposta' }).click();

  await expect(status, 'Se aparecer "muitos pedidos", rode e2e/preparar-usuarios.sh para zerar o limite.')
    .toHaveText('Pedido enviado. Respondemos em até 2 dias úteis.');
  await expect(status).toHaveAttribute('role', 'status');
  await expect(page.locator('[aria-invalid="true"]')).toHaveCount(0);
  await expect(page.getByLabel('Nome')).toHaveValue('');
  expect(page.url()).toBe(urlAntes);
  await page.locator('#contato').screenshot({ path: testInfo.outputPath('site-formulario-enviado.png') });
  expect(erros).toEqual([]);
});

test('teclado: Tab percorre a página com foco visível e contraste no fundo certo', async ({ page }) => {
  const erros = vigiarConsole(page);
  await page.setViewportSize({ width: 1366, height: 900 });
  await page.goto('/');

  await page.keyboard.press('Tab');
  await expect(page.getByRole('link', { name: 'Pular para o conteúdo' })).toBeFocused();
  await expect(page.getByRole('link', { name: 'Pular para o conteúdo' })).toBeInViewport();

  const vistos = [];
  for (let i = 0; i < 45; i++) {
    await page.keyboard.press('Tab');
    const foco = await page.evaluate(() => {
      const el = document.activeElement;
      if (!el || el === document.body) return null;
      const s = getComputedStyle(el);
      const escuro = !!el.closest('.escuro') && !el.closest('.claro');
      return {
        nome: (el.getAttribute('aria-label') || el.textContent || el.id || el.tagName).trim().slice(0, 40),
        estilo: s.outlineStyle, largura: parseFloat(s.outlineWidth), cor: s.outlineColor, escuro,
        armadilha: !!el.closest('.armadilha'),
      };
    });
    if (!foco) break;
    vistos.push(foco.nome);
    expect(foco.armadilha, 'O campo-armadilha não entra na ordem do Tab').toBe(false);
    expect(foco.estilo, `foco visível em "${foco.nome}"`).toBe('solid');
    expect(foco.largura, `contorno de 3px em "${foco.nome}"`).toBeGreaterThanOrEqual(3);
    // Azul (#005EC7) em fundo claro; azul-céu (#05A8F8) em fundo marinho: os dois passam de 3:1 no fundo.
    expect(foco.cor, `cor do foco em "${foco.nome}"`).toBe(foco.escuro ? 'rgb(5, 168, 248)' : 'rgb(0, 94, 199)');
  }
  expect(vistos.length).toBeGreaterThan(20);
  expect(vistos).toContain('Entrar');
  expect(vistos).toContain('licença ambiental');
  expect(erros).toEqual([]);
});

test('axe: sem problemas sérios ou críticos de acessibilidade, inclusive contraste 4,5:1', async ({ page }, testInfo) => {
  for (const largura of LARGURAS) {
    await page.setViewportSize({ width: largura, height: 900 });
    await page.goto('/');
    // Estado com erros do formulário visível, para o axe também medir as mensagens de erro.
    await page.getByRole('button', { name: 'Enviar pedido de proposta' }).click();
    await expect(page.locator('#cform-status')).toHaveText('Confira os campos destacados.');

    const resultado = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    await testInfo.attach(`axe-${largura}.json`, { body: JSON.stringify(resultado.violations, null, 2), contentType: 'application/json' });
    const graves = resultado.violations.filter((v) => ['serious', 'critical'].includes(v.impact))
      .map((v) => `${v.id} (${v.impact}): ${v.nodes.map((n) => n.target.join(' ')).slice(0, 3).join(', ')}`);
    expect(graves, `${largura}px`).toEqual([]);
  }
});

test('efeitos do mouse: etapas, caixas de contratação e níveis da organização', async ({ page }) => {
  const erros = vigiarConsole(page);
  await page.setViewportSize({ width: 1366, height: 900 });
  await page.goto('/#como-funciona');

  // Etapa: bolinha azul-escura com número branco e o texto em azul-claro.
  const etapa = page.locator('.flow li').nth(2);
  await etapa.hover();
  await expect.poll(() => etapa.evaluate((li) => getComputedStyle(li, '::before').backgroundColor)).toBe('rgb(0, 11, 72)');
  expect(await etapa.evaluate((li) => getComputedStyle(li, '::before').color)).toBe('rgb(255, 255, 255)');
  await expect.poll(() => etapa.locator('.passo').evaluate((p) => getComputedStyle(p).backgroundColor)).toBe('rgb(227, 244, 254)');

  // Caixas de contratação: fundo azul-claro.
  const caixa = page.locator('.offer > div').nth(3);
  await caixa.scrollIntoViewIfNeeded();
  await caixa.hover();
  await expect(caixa.locator('h3')).toHaveText('Posto Dedicado');
  await expect.poll(() => caixa.evaluate((d) => getComputedStyle(d).backgroundColor)).toBe('rgb(227, 244, 254)');

  // Níveis da organização: saltinho para cima.
  const nivel = page.locator('.tree li').nth(3);
  await nivel.scrollIntoViewIfNeeded();
  await nivel.hover();
  await expect.poll(() => nivel.evaluate((li) => getComputedStyle(li).transform)).not.toBe('none');

  // Menu e rodapé com os textos novos.
  await expect(page.locator('.top nav')).toContainText('Como Funciona');
  await expect(page.locator('.top nav')).toContainText('Segurança Jurídica');
  await expect(page.locator('footer')).toContainText('Acervium | Sistema de Digitalização e Arquivo Público Municipal');
  await expect(page.locator('footer')).toContainText('Um produto desenvolvido pela WeZ | Agência Digital');
  expect(erros).toEqual([]);
});

test('aviso de cookies: aparece na primeira visita, rejeitar fecha e a Declaração reabre', async ({ page }, testInfo) => {
  const erros = vigiarConsole(page);
  for (const largura of [1366, 390]) {
    await page.context().clearCookies();
    await page.setViewportSize({ width: largura, height: 900 });
    await page.goto('/');
    const aviso = page.locator('#aviso-cookies');
    await expect(aviso).toBeVisible();
    await expect(aviso).toContainText('Usamos cookies só para o site funcionar');
    await expect(aviso.getByRole('link', { name: 'Declaração de Cookies' })).toHaveAttribute('href', /\/privacidade#cookies$/);

    // Com o aviso aberto, o axe continua sem problemas sérios ou críticos.
    const axe = await new AxeBuilder({ page }).include('#aviso-cookies').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(axe.violations.filter((v) => ['serious', 'critical'].includes(v.impact)).map((v) => v.id), `${largura}px`).toEqual([]);
    await page.screenshot({ path: testInfo.outputPath(`aviso-cookies-${largura}.png`) });

    await aviso.getByRole('button', { name: 'Rejeitar cookies' }).click();
    await expect(aviso).toBeHidden();
    expect((await page.context().cookies()).find((c) => c.name === 'acervium_estatisticas')?.value).toBe('nao');
    await page.reload();
    await expect(page.locator('#aviso-cookies')).toBeHidden();
  }

  // Gerenciar: mostra as opções; marcar estatísticas e salvar grava "sim".
  await page.context().clearCookies();
  await page.goto('/privacidade');
  const aviso = page.locator('#aviso-cookies');
  await aviso.getByRole('button', { name: 'Gerenciar cookies' }).click();
  await expect(aviso.getByRole('button', { name: 'Gerenciar cookies' })).toHaveAttribute('aria-expanded', 'true');
  await aviso.getByLabel(/Estatísticas de visitas/).check();
  await aviso.getByRole('button', { name: 'Salvar escolha' }).click();
  await expect(aviso).toBeHidden();
  expect((await page.context().cookies()).find((c) => c.name === 'acervium_estatisticas')?.value).toBe('sim');

  // A Declaração de Cookies reabre o aviso, com a escolha atual marcada.
  await page.locator('#cookies').getByRole('button', { name: 'Gerenciar cookies' }).click();
  await expect(aviso).toBeVisible();
  await aviso.getByRole('button', { name: 'Gerenciar cookies' }).click();
  await expect(aviso.getByLabel(/Estatísticas de visitas/)).toBeChecked();
  expect(erros).toEqual([]);
});
