# Tarefas: Redesenho · Fase 1 (Fundação)

Skills: `incremental-implementation` + `frontend-ui-engineering` + `test-driven-development`; conferir com `browser-testing-with-devtools` e `accessibility-engineering`; `code-review-and-quality` antes da PR.

## Tarefa 1: Tokens, fontes e etiquetas

**Descrição:** (Onest com os pesos 400, 500, 600 e 700) substituir `@theme`, `.dark`, as 12 etiquetas e `--flow-cat-*` pelos blocos de `redesenho-tokens.css`; apagar o bloco de variantes da Inter (cv05/cv08); trocar a fonte; acrescentar `OLIVA` e os 11 `swatch()` novos ao `TagColor`.

**Critérios de aceite:**
- [x] O `ThemeTokensTest` tem os 5 tokens novos e os 6 pares novos, e passa de 4,5:1 nos dois temas (a simulação de 10/12 já passa, exceto o valor exato de `bubble-out` e o contorno de etiqueta: ver a decisão em `plan.md`)
- [x] O seletor de cor em Configuração › Etiquetas mostra 12 tons, com o Oliva antes da Ardósia
- [x] A interface usa Onest; o protocolo e a versão usam JetBrains Mono

**Verificação:**
- [x] `php artisan test --filter "ThemeTokens|TagColor"`, depois a suíte inteira
- [x] `npm run build` sem erro, com os `.woff2` da Onest em `public/build`
- [x] DevTools: Fila, conversa e Configuração, no claro e no escuro

**Depende de:** nada
**Arquivos:** `resources/css/app.css`, `vite.config.js` (ou `package.json`), `app/Enums/TagColor.php`, `tests/Unit/ThemeTokensTest.php`, `tests/Unit/TagColorTest.php`
**Tamanho:** M

## Tarefa 2: Trazer a especificação para o repositório

**Descrição:** o `entrega-redesenho.zip` e a pasta `design-system-novo/` somem do projeto; guarde o zip fora daqui antes. Mover `design-system-novo/docs/redesenho/` para `docs/redesenho/` (sem o README da raiz do pacote, que é cópia); apagar o `redesenho-tokens.css` depois da tarefa 1; corrigir o caminho na seção Skills do `CLAUDE.md`. O `DESIGN.md` novo e o `PRODUCT.md` ficam para o fim do redesenho, quando o código já os descrever.

**Critérios de aceite:**
- [x] `docs/redesenho/01…05` no repositório; `design-system-novo/` sai do git status

**Verificação:** `git status` limpo, sem o pacote solto
**Depende de:** 1
**Arquivos:** `docs/redesenho/*`, `CLAUDE.md`
**Tamanho:** XS

## Tarefa 3: Ícone e `<head>`

**Descrição:** copiar os 7 arquivos de `public/`; no `partials/head`, em `errors/layout` no `welcome` e em `restore/progress`: links do manifest (a CSP já cobre: `default-src 'self'`), dois `theme-color` (claro/escuro) e o título no formato "Tela · Empresa".

**Critérios de aceite:**
- [x] A aba mostra o ícone novo; o Lighthouse reconhece o manifest
- [x] O título segue "Tela · Empresa" (o contador "(N)" depende da pergunta em aberto)

**Verificação:** suíte inteira (nenhum teste confere `<title>` hoje, a não ser os de gráfico, que usam `<title>` do SVG); DevTools › Application › Manifest
**Depende de:** nada
**Arquivos:** `public/*`, `resources/views/partials/head.blade.php`, `resources/views/errors/layout.blade.php`, `resources/views/welcome.blade.php`, `resources/views/restore/progress.blade.php`
**Tamanho:** S

### Checkpoint A (tarefas 1 a 3)
Relatório: conferente-visual, 10/12 (sem regressão grave; achados distribuídos nas tarefas 4–5 e no plano).
- [x] Suíte, PHPStan e Pint verdes; `npm run build` ok
- [x] Olhar o app no claro e no escuro com o dono (liberado em 10/12)

## Tarefa 4: Botões e campos

**Descrição:** (o `filled` do Flux é `bg-zinc-800/5`, sem borda, e o botão `base` usa `rounded-lg`, que vira 14 px: os dois precisam de CSS por cima) aplicar `02-componentes.md` nos botões (32 px, `radius-md`; secundário com `surface`, `line-strong` e `shadow-1`; hover só com `@media (hover: hover)`; ativo `translateY(1px)`) e nos campos (borda `line-strong`, `shadow-1`, foco com anel de 2 px em `accent-content`).

**Achados do checkpoint A que entram aqui:** (1) texto do menu lateral usa o cinza do Flux (zinc-500, 4,49:1 sobre o `canvas` novo) — trocar por token `ink-2`/`ink-3`; (2) anel de foco inconsistente (links do menu e abas de Configuração em `ink-2` no escuro; "Pular para o conteúdo" em `accent`) — um anel só, `accent-content`; (3) interruptor (32×20) e checkbox do editor (13×13) abaixo de 24 px.

**Critérios de aceite:**
- [x] Texto do menu lateral ≥ 4,5:1 nos dois temas (token, não cinza do Flux)
- [x] O foco é visível em botão, campo e select nos dois temas, com o mesmo anel em todo lugar
- [x] `ViewConventionsTest` continua verde (as regras de tamanho do `docs/ui-botoes.md` não mudam)

**Verificação:** suíte inteira; DevTools (Tab em Configuração › Empresa e no Login)
**Depende de:** 1
**Arquivos:** `resources/css/app.css` e, se precisar, `docs/ui-botoes.md`
**Tamanho:** S

## Tarefa 5: Segmentado, menu e popover

**Descrição:** trilho `muted` com o item ligado em `surface` + `shadow-1`; menu e dropdown com `radius-lg`, `shadow-2` e itens de 32 px; o popover próprio com o mesmo visual do menu.

**Achado do checkpoint A:** no escuro, o contador do item ativo do segmentado da Fila dá 4,15:1 (`ink-2` sobre o cinza do Flux) — o ativo vai para `surface`/`muted` de token.

**Critérios de aceite:**
- [x] Contador e rótulo do segmentado ativo ≥ 4,5:1 nos dois temas
- [x] Os 3 segmentados (Fila, Relatórios, Aparência) e os menus seguem o visual novo
- [x] O popover ainda fecha com Esc e com clique fora, e devolve o foco ao gatilho

**Verificação:** suíte inteira + `tests/js` do popover; DevTools
**Depende de:** 1
**Arquivos:** `resources/css/app.css`, `resources/views/components/popover.blade.php`
**Tamanho:** S

## Tarefa 6: Diálogo, toast e faixa de aviso (só o visual do que já existe)

**Descrição:** fica fora daqui, e vai para a fase Inbox como decisão do dono, o que muda comportamento: as variantes novas `bot`/`ok`/`info`, as faixas que o pacote não desenha (`BannerTest`, `DismissibleBannersTest`), a faixa compacta virando callout (`AlertBannersCompactTest`) e a confirmação por palavra de Backup e Sistema. O toast do Flux aceita `position`; a duração de 6 s é conferida no código. Entra: o diálogo de confirmação com 440 px, `radius-xl`, `shadow-3` e a caixa `danger-soft` com "Isso não pode ser desfeito." quando há perda; o toast com fundo `ink`, embaixo no centro, por 6 s; a faixa de aviso nas variantes `danger`/`warn`/`bot`/`ok`/`info`.

**Critérios de aceite:**
- [x] O toast usa `role="status"` (o de erro, `role="alert"`)
- [x] A faixa de WhatsApp desconectado e a de reconectando seguem o visual novo, com ícone e texto (não só cor)

**Verificação:** suíte inteira + `tests/js` do `confirm-dialog`; DevTools
**Depende de:** 1
**Arquivos:** `resources/views/components/confirm-dialog.blade.php`, `resources/views/livewire/alerts/banner.blade.php`, `resources/views/layouts/app/sidebar.blade.php` (toast), `resources/css/app.css`
**Tamanho:** M

### Checkpoint B (fim da fase)
- [ ] Suíte, PHPStan, Pint e build verdes
- [ ] `accessibility-engineering`: Tab percorre Fila, conversa e Configuração sem perder o foco; `prefers-reduced-motion` desliga as animações
- [ ] Revisão independente (Opus) do diff, depois a PR da fase 1 quando o dono pedir

## Correções do checkpoint B

- [x] Contorno da etiqueta de conversa sem opacidade; anel de foco e ícones do toast legíveis; toast-role.js removido; menu do canal herda o destrutivo; raios do redesenho; checkbox de 24 px só no editor; migração de paleta congelada; shadow-2 no popover de respostas rápidas; segmentado de Período em sm; nome do rodapé em ink-2; erro de campo em 12 px; anel de foco sem transição; start_url no manifest; toast em 6 s. Relatório: correcoes-b-relatorio.md.
