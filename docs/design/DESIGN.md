# Sistema de design do Acervium: painel da plataforma

O painel da plataforma (`/plataforma`) é o console da equipe que opera o Acervium. O visual parte da logomarca: um "A" branco sobre azul-marinho, com destaque em azul-céu.

Arquivos:
- **Tokens:** `backend/public/css/tokens.css` (compartilhado pelo sistema e pelo site/landing).
- **Folha de estilo:** `backend/public/css/plataforma.css`.
- **Layout:** `backend/resources/views/layouts/plataforma.blade.php`.
- **Tokens:** `design-tokens.json`, nesta pasta.

## Princípios

1. **A marca na moldura, a informação no centro.** A barra lateral usa o azul-marinho da logomarca em degradê vertical, com o símbolo. A área de trabalho é clara e sóbria, para leitura de números e tabelas.
2. **Azul-céu só para o que pede atenção positiva:** o botão de ação principal, a aba ativa, o item atual do menu e as barras de progresso. Ação de rotina usa o azul-marinho ou o contorno.
3. **Estado tem cor e texto.** Os selos de situação (ativo, em implantação, atenção, crítico) sempre trazem a palavra. A cor nunca é a única pista (WCAG 1.4.1).
4. **Legibilidade antes de estilo.** A fonte é a Atkinson Hyperlegible Next, criada para baixa visão, e os números usam algarismos tabulares. O texto suave (`#4B5A78` sobre branco) tem contraste de 7,4:1.
5. **Sem enfeite gratuito.** Não há vidro fosco, animação de rolagem nem degradê roxo. Os únicos degradês são o da barra lateral e o do selo do plano Completo, porque vêm da logomarca.
6. **Política de segurança estrita.** Nada de `style` no HTML. As barras de progresso usam as classes `pct-0` a `pct-100`, de 5 em 5.

## Cores

| Token | Valor | Uso |
|---|---|---|
| `--acv-marinho-800` | `#000B48` | Texto principal, botão primário e fundo da barra lateral (marca) |
| `--acv-marinho-700` | `#001C53` | Topo do degradê da barra lateral |
| `--acv-marinho-900` | `#000824` | Base do degradê da barra lateral |
| `--acv-ceu-500` | `#099BF6` | Botão de destaque, aba ativa e barras de progresso |
| `--acv-ceu-400` | `#05A8F8` | Rótulo "PLATAFORMA" e indicador do menu |
| `--acv-azul-600` | `#005EC7` | Links e ícones dos indicadores |
| `--acv-fundo` | `#F4F6FB` | Fundo da área de trabalho |
| `--acv-linha` | `#DCE3EF` | Bordas de cartões e tabelas |
| `--acv-texto-suave` | `#4B5A78` | Textos de apoio |
| `--acv-ok` / `--acv-ok-fundo` | `#16683F` / `#E3F4EA` | Selo "ativo", "ok" e "íntegra" |
| `--acv-atencao` / `--acv-atencao-fundo` | `#8A4B00` / `#FFF1D6` | Selos de atenção |
| `--acv-critico` / `--acv-critico-fundo` | `#A61B1B` / `#FDE6E4` | Selos e barras críticos |

Estas são as mesmas cores do protótipo (`prototipo/index.html`: `--navy`, `--navy2`, `--sky`, `--sky2`, `--acc`), o que mantém a aplicação e o protótipo coerentes.

## Tipografia

| Papel | Tamanho e peso |
|---|---|
| Título da página (h1) | 22 px, 700 |
| Título de cartão (h2) | 16 px, 700 |
| Número de indicador | 26 px, 800, algarismos tabulares |
| Texto | 15 px, 400; altura de linha 1,5 |
| Rótulo de campo | 13 px, 700 |
| Cabeçalho de tabela | 11 px, 700, maiúsculas, espaçamento de 0,5 px |
| Código ou hash | Atkinson Hyperlegible Mono, 13 px |

## Espaço, raio e sombra

- **Espaçamento:** múltiplos de 4 px (4, 8, 12, 16, 20, 24, 32). O conteúdo tem margem de 32 px no computador e 16 px no celular.
- **Raio:** 6 px em botões e campos, 10 px em ícones e avisos, 14 px em cartões.
- **Sombra:** uma só, discreta (`--acv-sombra-1`). A separação vem da borda, não da sombra.

## Componentes

| Componente | Classe | Observação |
|---|---|---|
| Indicador | `.kpi` (`.ok`, `.atencao`, `.critico`) | Ícone em quadrado colorido, número e rótulo |
| Cartão | `.cartao`, `.cartao-cab`, `.cartao-corpo` | Cabeçalho com título, descrição e ações à direita |
| Selo | `.selo` (`.ok`, `.marca`, `.atencao`, `.critico`) | Ponto e texto |
| Plano | `.plano` (`.essencial`, `.profissional`, `.completo`) | Etiqueta do plano |
| Sigla do cliente | `.sigla` (`.grande`) | "Avatar" com a sigla, no degradê da marca |
| Barra | `.barra` com `<i class="pct-N">` | `.atencao` acima de 80% e `.critico` acima de 90% |
| Abas | `.abas` com `aria-current="page"` | Sublinhado em azul-céu |
| Botões | `.btn` com `.btn-primario`, `.btn-destaque`, `.btn-secundario` ou `.btn-sm` | Altura mínima de 38 px (32 px no pequeno) |

## Acessibilidade

- Foco visível em todo elemento interativo: contorno sólido de 3 px, `--acv-foco-cor` (azul-600, 5,7:1) em fundo claro e `--acv-foco-escuro` (céu-400, 7:1) em fundo marinho. O anel translúcido antigo (`--acv-foco`) ficava abaixo de 3:1.
- Borda de campo de formulário: `--acv-linha-campo` `#7A88A6` (3,6:1 no branco). `--acv-linha-forte` segue para divisórias e botão secundário.
- Link "Ir para o conteúdo", e regiões `aside`, `nav`, `main` e `footer`.
- As barras são decorativas (`aria-hidden`); o valor também aparece em texto ou fica em `.sr`.
- Até 900 px de largura, a barra lateral vira faixa horizontal no topo. Até 560 px, os indicadores ficam dois por linha.
- Movimento reduzido: as transições são desligadas.

## Fora do escopo desta rodada

- **Modo escuro no painel da plataforma.** A aplicação dos clientes e o protótipo já têm; os tokens estão prontos para receber a variante.
- **Mesmo visual nas telas dos clientes** (Gestão, Pedidos LAI). É o próximo passo natural: trocar `app.css` pelos mesmos tokens.
