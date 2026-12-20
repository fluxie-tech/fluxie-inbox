# Prompt: README de vitrine e site de documentação do Fluxie Inbox

> Para colar numa janela de contexto nova. A intenção abaixo foi fechada em entrevista com o dono em 15/12/2026 (confiança ≥ 95%).
> Siga o processo completo do agent-skills. Nada de código antes de a spec ser aprovada.

## Prompt

Você vai dar ao Fluxie Inbox (repositório público `fluxie-tech/fluxie-inbox`, MIT, Laravel 13 + Livewire 4 + Flux) a apresentação de
um projeto self-hosted com muitas estrelas. Isso cobre um README de vitrine e um site de documentação. Leia antes: `CLAUDE.md`, `PRODUCT.md`
(público, terminologia, o que **não** inventar), `DESIGN.md` (cores claro/escuro, telas), `CONSTRAINTS.md` e `docs/deploy.md`.

### Intenção confirmada (não reabrir; dúvida nova, pergunte com AskUserQuestion)

- **Público:** quem instala (dono de PME e técnico/integrador, Coolify) e devs da comunidade, **com o mesmo peso**. O topo é vitrine do
  produto. Mais abaixo vem uma parte técnica forte.
- **Idioma:** só português do Brasil. Sem versão em inglês.
- **Duas PRs, uma spec:**
  - **PR 1, README e companhia:**
    - `README.md` novo.
    - Banner SVG novo (claro e escuro).
    - Screenshots e GIF.
    - Arquivos de comunidade.
    - Configuração do repositório no GitHub.
  - **PR 2, site:** site VitePress em `site/`, publicado no GitHub Pages por Action. O README ganha o link para ele.
- **Imagens:** **uma única leva**, capturada de um app local com **dados fictícios** de um seeder de demonstração. Não há comando mantido
  nem CI de captura por enquanto.

### Fora do escopo

Versão em inglês; automação das capturas (comando ou workflow); domínio próprio (usar `fluxie-tech.github.io/fluxie-inbox`); docs
para devs no site; marca nova além do banner; mudanças no app (telas, rotas, comportamento). A **única exceção** é o seeder de demonstração e o teste dele.

### Regras que não se dobram

- **Nada inventado:** sem depoimentos, números de clientes, preços ou métricas que o repositório não prove. O uso real aparece só
  de forma genérica ("em produção com número real desde 27/11/2026"). **Nunca** o nome do cliente.
- **Nenhum dado real** nas imagens: nomes, telefones, fotos e mensagens vêm do seeder fictício. As capturas `Captura de tela 2026-11-*.png` da raiz
  não podem ser usadas.
- **Terminologia do PRODUCT.md:** "Automação" (nunca "Bot"), "Fila", "protocolo", "setor", "etiqueta", "resposta rápida", "nota privada".
  Voz direta, sem jargão nas partes para quem instala e usa.
- **Badge só com fonte real.** Exemplos: release (`v0.12.2` hoje), workflow `tests.yml`, licença MIT, PHP/Laravel. Cobertura só
  se houver fonte pública. Nada de badge decorativo quebrado.
- **O material interno do `docs/` não vai para o site:** `auditoria-*`, `relatorio-seguranca-*`, `arquivo/`, `ia/`, `prompt-*`,
  `*-prompt.md`. O site publica só uma seleção revisada.
- **Seeder de apresentação novo (ex.: `ApresentacaoSeeder`):** os cenários de `database/seeders/Cenarios/` e o `AmbienteDeTesteSeeder` servem para
  testar funcionalidade (nomes longos, fila de 150, casos extremos) e **não** servem de vitrine. Monte dados próprios para as capturas, coerentes e com
  cara de empresa real fictícia (de preferência uma distribuidora, o segmento do template de Automação):
  - contatos com nomes e fotos/avatares plausíveis;
  - conversas naturais em português;
  - fila com volume crível, mistura de estados e um SLA estourando;
  - relatórios e auditoria com números redondos e verossímeis;
  - Automação publicada.

  Ele usa a mesma guarda (`SoRodaEmAmbienteDeTeste`, só `local`/`testing`), pode reaproveitar factories e seeders de base (setores, etiquetas,
  fluxo padrão), mas **não** os cenários de teste. Tem teste próprio: roda, recusa fora de `local`/`testing` e cria o que cada tela da galeria precisa.
  Fotos e avatares sem direito de uso de terceiros: gerados ou de banco livre com licença registrada.
- **O que mexe fora do repositório pede confirmação antes:** `gh repo edit` e ativar o GitHub Pages. Não faça release nem deploy.
- **Entrega:** branch nova a partir da `main` atualizada, PR com CI verde e `composer check:task` no fim. Commits e PRs em português.

### Processo (agent-skills)

1. **`spec-driven-development`**. Escreva a spec em `docs/specs/` a partir da intenção acima. Ela precisa ter:
   - O esqueleto do README seção por seção.
   - A lista de telas a capturar.
   - A estrutura do site.
   - A pasta única das imagens, compartilhada por README e site sem cópia duplicada.
   - Os critérios de aceite das duas PRs.

   **Pare para aprovação.**
2. **`source-driven-development`**. Use Context7 e a documentação oficial antes de configurar:
   - VitePress: tema, busca local em pt-BR, `base` para o Pages de projeto, data loader para as Releases.
   - GitHub Pages: deploy por Actions.
   - Recursos de Markdown do GitHub: `<picture>`, `#gh-dark-mode-only`, alertas `> [!NOTE]`, Mermaid.
   - shields.io.
3. **`planning-and-task-breakdown`**. Monte o plano em fatias verificáveis, uma PR de cada vez.
4. **`incremental-implementation`**, com **`test-driven-development`** para o seeder. Use
   **`ci-cd-and-automation`** para o workflow do site, **`browser-testing-with-devtools`** (MCP chrome-devtools) para as capturas e **`frontend-ui-engineering`** para o banner.
5. **`accessibility-engineering`**. Confira:
   - `alt` descritivo em toda imagem.
   - Contraste do banner nos dois temas.
   - Hierarquia de títulos do README e do site.
6. **`code-review-and-quality`** antes de cada PR. Revise também os links, porque nenhum pode estar quebrado.
7. **`git-workflow-and-versioning`** para branch, commits e PR. **`documentation-and-adrs`** para registrar no `docs/deploy.md` ou no
   `CONTRIBUTING` como refazer as capturas à mão.

### PR 1: o que entregar

**Topo do README (vitrine):**
- **Banner SVG** com nome e slogan, nas cores do `DESIGN.md` (`accent #1763D1`, `ink #0F1B2D`, fundo `canvas`/`canvas-dark`).
  - Versões clara e escura via `<picture>` + `prefers-color-scheme`.
  - Exporte também um PNG de 1280×640 para a imagem social.
- **Slogan de uma linha** e a **linha de links** no padrão Twenty/Documenso: Documentação · Instalação · Novidades · Reportar problema.
  O link Documentação entra na PR 2.
- **Badges** (shields.io, todos com a mesma aparência).
- **GIF do fluxo principal**, com 10 a 15 s: a mensagem chega na Fila, o atendente pega, responde e encerra.
  - Peso alvo abaixo de 5 MB.
  - Hoje não há ffmpeg/gifski na máquina. **Pergunte antes de instalar** qualquer ferramenta.

**Corpo do README:**
- **Por que o Fluxie Inbox:** 3 ou 4 pontos do posicionamento no `PRODUCT.md`:
  - self-hosted, com os dados na casa;
  - WhatsApp sem custo por conversa da Meta;
  - feito para atendente leigo;
  - controle do supervisor.
- **Recursos** agrupados por papel (atendente, supervisor, administrador), com ícone/emoji discreto.
- **Galeria de telas** com versões claro/escuro e uma do celular (390 px), sendo no mínimo:
  - Fila e conversa;
  - editor visual da Automação;
  - SLA e relatórios;
  - auditoria;
  - canal com QR;
  - backup;
  - Inbox no celular.

  Use `<details>` para as telas secundárias e capture em 1440×900 ou 1920×1080, sem barra de navegador.
- **Instalação rápida:** o caminho do Coolify, resumido, com link para o guia completo. Use alertas `> [!IMPORTANT]` onde houver risco,
  por exemplo "use o compose da Release, nunca o da `main`".
- **Para devs:**
  - Stack em tabela.
  - Diagrama Mermaid da arquitetura: webhook WAHA → filas Redis → workers → Reverb → painel.
  - Rodar localmente.
  - Régua de qualidade, com a tabela atual condensada.
- **Roadmap curto**, só com o que está em aberto no `PRODUCT.md`: IA depois da v1, outros segmentos.
- **Seções finais:**
  - Comunidade e contribuição;
  - Segurança (link para o `SECURITY.md`);
  - Contribuidores (contrib.rocks);
  - Histórico de estrelas (star-history, com tema claro/escuro);
  - Licença.

**Arquivos de comunidade:**
- `CONTRIBUTING.md`, que inclui como refazer as capturas.
- `SECURITY.md`. Aproveite o `docs/security.md` e confira se não expõe nada interno.
- `CODE_OF_CONDUCT.md` (Contributor Covenant em pt-BR).
- `.github/ISSUE_TEMPLATE/`: bug e sugestão, em formulário YAML, mais o `config.yml`.
- `.github/pull_request_template.md`.

**Configuração do GitHub (com `gh repo edit`, depois de confirmar):**
- Descrição de uma linha.
- Tópicos: `whatsapp`, `helpdesk`, `customer-support`, `atendimento`, `self-hosted`, `laravel`, `livewire`, `waha`, `coolify`,
  `open-source`. Ajuste se a pesquisa indicar melhores.
- Homepage: a URL do site na PR 2.
- A imagem social o GitHub só aceita por upload manual. Deixe o passo a passo para o dono: Settings → Social preview, PNG 1280×640.

### PR 2: o que entregar

**O site:** VitePress em `site/`.
- `package.json` **próprio**, isolado do `package.json` da raiz. A raiz força o `vite` para `vite-plus` por `overrides`, e o site não pode herdar isso.
- Busca local (`provider: 'local'`, com a interface traduzida para pt-BR em `search.options.locales.root.translations`), tema claro/escuro com as cores do `DESIGN.md` e a mesma pasta de imagens da PR 1.

**Seções:**
- **Instalar e administrar.** Parta de `docs/deploy.md` e `docs/backup-e-restauracao.md`, revisados para leitor externo:
  - Coolify passo a passo;
  - código de instalação e primeiros passos;
  - canal e QR;
  - atualização pelo app;
  - backup e restauração;
  - Google Contatos;
  - diagnóstico.
- **Manual de uso por papel:**
  - atendente: Fila, tickets, transferência, notas privadas, respostas rápidas;
  - supervisor: SLA, redistribuição, etiquetas, Automação, relatórios, auditoria;
  - administrador: setores, horário, usuários, empresa.

  Cada página leva screenshots e linguagem simples.
- **Novidades:** gerada das Releases do GitHub no build, sem copiar à mão.

**Publicação:**
- Workflow `.github/workflows/docs.yml`: build e deploy no Pages, disparado por mudança em `site/**` e por release publicada.
  Siga o modelo oficial do VitePress (`actions/configure-pages`, `upload-pages-artifact`, `deploy-pages`, `permissions: pages: write, id-token: write`).
  Use `base: '/fluxie-inbox/'` e passe o `actionlint` (`.github/actionlint.yaml`).
  As Releases vêm do dono (o `release-image.yml` já dispara em `release`), então `release: published` funciona como gatilho.
- `site/` entra no `.github/dependabot.yml` (ecossistema npm, `directory: "/site"`) e no audit de npm do CI, porque surge um segundo `package.json`.
- Ativar o Pages com fonte "GitHub Actions" **depois de confirmar com o dono**.
- README: link Documentação na linha de links e homepage do repositório apontando para o site.

### Referências estudadas (padrões, não cópia)

- **chatwoot/chatwoot:** produto análogo (atendimento omnichannel). Header claro/escuro com `#gh-light-mode-only`/`#gh-dark-mode-only`,
  recursos em blocos com emoji, seções Documentation, Deployment, Security e Contributors.
- **louislam/uptime-kuma:** ícone centralizado, slogan de uma linha, badges, instalação curta e "More Screenshots" no fim.
- **immich-app/immich:** logo centralizado, slogan em `<h3>` e uma screenshot grande logo no topo.
- **twentyhq/twenty:** linha de links com ícones (Website · Documentation · Roadmap), `<picture>` claro/escuro, "Why Twenty" antes da instalação.
- **documenso/documenso:** linha de links, Tech Stack, Self Hosting e Troubleshooting.
- **GitHub Blog:** "How to make your images in Markdown on GitHub adjust for dark mode and light mode" (`<picture>`).
- Guias de 2026 sobre READMEs que ganham estrelas concordam em: título e descrição de uma linha primeiro (aparecem na busca e na prévia
  social), demo visual logo no topo, início rápido curto, seção "por quê" e links de comunidade.

### Critérios de aceite

- [ ] GIF e screenshot principal aparecem antes da seção de instalação. Os dois temas do GitHub exibem banner e telas certos.
- [ ] Nenhuma imagem tem dado real. Todo texto confere com o `PRODUCT.md` e não traz número inventado nem nome de cliente.
- [ ] Todos os links e badges respondem (verificados por script). Toda imagem tem `alt`.
- [ ] O seeder de demonstração tem teste e recusa rodar fora do ambiente de teste/local.
- [ ] O site é publicado no Pages, a busca funciona em português, a página Novidades lista as Releases e nenhum arquivo interno do `docs/` é publicado.
- [ ] O CI fica verde nas duas PRs, o `composer check:task` passa e o `CONSTRAINTS.md` não é enfraquecido.
- [ ] O relatório final traz os links das PRs, a lista das imagens geradas, o passo manual da imagem social e o que ficou de fora.
