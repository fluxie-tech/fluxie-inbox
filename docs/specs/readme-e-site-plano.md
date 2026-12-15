# Plano: README de vitrine e site (PR 1 e PR 2)

Spec: `docs/specs/readme-e-site.md` (aprovada em 15/12/2026). Execução por subagentes: Haiku em tarefa pequena, Sonnet (medium/high) no que pede
julgamento, Opus em revisão e banner. Os subagentes não fazem commit; o orquestrador comita cada fatia.

## Fontes conferidas (passo 2, 15/12/2026)

- **VitePress 1.6.4** (estável; 2.0 é alpha). Node 18+, CI em Node 24. `base: '/fluxie-inbox/'`; imagem de `public/` em Markdown e no hero
  recebe o base sozinha; no `head` não (favicon e `og:image` com o caminho inteiro). Busca: `search.options.locales.root.translations`
  (button e modal.footer). Textos do tema: `outline.label`, `docFooter`, `darkModeSwitchLabel` etc. Cores: `--vp-c-brand-1/2/3/soft` em
  `:root` e `.dark`. Link quebrado falha o build (`ignoreDeadLinks` falso). Data loader `*.data.ts` com `defineLoader`; a API de releases
  com `Accept: application/vnd.github.html+json` já traz `body_html` (sem renderizador); filtrar `prerelease` e limitar a 15.
- **Pages:** `actions/checkout@v7`, `setup-node@v7`, `configure-pages@v6`, `upload-pages-artifact@v5`, `deploy-pages@v5`; `permissions:
  contents: read, pages: write, id-token: write`; `concurrency: pages` sem cancelar. Pages hoje desligado; ligar com
  `gh api -X POST repos/fluxie-tech/fluxie-inbox/pages -f build_type=workflow` (pedir antes). Release criada com `GITHUB_TOKEN` não dispara
  outro workflow; as Releases são do dono, então `release: published` serve.
- **GitHub Markdown:** alertas NOTE/TIP/IMPORTANT/WARNING/CAUTION; Mermaid; `<details>`; `<picture>` suportado (o sufixo `#gh-dark-mode-only`
  é antigo: usar `<picture>`).
- **Badges (200, conferidos):** `github/v/release`, `github/actions/workflow/status/.../tests.yml?branch=main`, `github/license`, e PHP e Laravel
  por `badge/dynamic/json` do `composer.json` da `main` (`$.require.php` mostra `^8.3`; `$.require["laravel/framework"]`). Sem `prefix`.
- **star-history:** `https://api.star-history.com/svg?repos=fluxie-tech/fluxie-inbox&type=Date` (+`&theme=dark`). contrib.rocks responde,
  mas com repositório de um contribuidor sai pequeno: conferir no navegador.
- **Aviso privado de vulnerabilidade:** já ligado.
- **Tópicos (repositórios por tópico):** whatsapp 11 mil, customer-support 3,7 mil, helpdesk 2,8 mil, livewire 2,8 mil, ticketing-system 1,5 mil,
  coolify 509, waha 103, atendimento 42. Proposta: `whatsapp`, `helpdesk`, `customer-support`, `ticketing-system`, `atendimento`,
  `self-hosted`, `laravel`, `livewire`, `waha`, `coolify`, `open-source`, `live-chat`.
- **Contributor Covenant 2.1 pt-BR:** `EthicalSource/contributor_covenant`, `content/version/2/1/code_of_conduct.pt-br.md`.
- **opentype.js 2.0.2:** `opentype.parse(readFileSync(f))`, `getPath`, `toPathData`; lê TTF/OTF/WOFF, não WOFF2. Onest em WOFF por
  `@fontsource/onest` (OFL).

## PR 1

| # | Fatia | Quem | Depende | Verificação |
|---|---|---|---|---|
| 1 | Teste e `ApresentacaoSeeder` (TDD) | Sonnet high | — | teste verde, Pint, PHPStan |
| 2 | Banner claro/escuro (SVG em curvas) e `social.png` | Opus | — | contraste ≥ 4,5:1, render nos dois temas |
| 3 | Arquivos de comunidade, `.dockerignore` | Haiku | — | YAML válido, links |
| 4 | WAHA de mentira, leva de capturas e GIF | orquestrador + Sonnet medium | 1 | lista da spec completa, sem dado real, pesos |
| 5 | README | Sonnet high | 2, 4 | esqueleto da spec, termos do PRODUCT.md |
| 6 | Seção de capturas do CONTRIBUTING | Haiku | 4 | refeita do que foi feito de fato |
| 7 | Revisão (código, a11y, links por script, busca por nome do cliente) | Opus + Haiku | 1–6 | achados resolvidos |
| 8 | `composer check:task`, PR, CI verde; `gh repo edit` depois de confirmar | orquestrador | 7 | CI verde |

## PR 2 (branch nova depois do merge da PR 1)

| # | Fatia | Quem | Verificação |
|---|---|---|---|
| 1 | `site/` com `package.json` próprio, config, tema, busca pt-BR, início | Sonnet high | `docs:build` |
| 2 | Instalar e administrar (de `docs/deploy.md` e `backup-e-restauracao.md`, sem o interno) | Sonnet medium | build, sem "staging"/"Para nós" |
| 3 | Manual por papel | Sonnet medium | build, termos |
| 4 | Novidades (loader) | Haiku | página lista as estáveis |
| 5 | `docs.yml`, Dependabot, audit de npm do `site/` | Sonnet medium | `actionlint` |
| 6 | README: link Documentação | Haiku | links |
| 7 | Revisão e PR; ligar o Pages e a homepage depois de confirmar | Opus + orquestrador | site no ar, busca, Novidades |
