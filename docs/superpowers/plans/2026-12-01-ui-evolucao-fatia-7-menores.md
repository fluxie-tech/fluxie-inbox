# Evolução da interface, fatia 7: menores da crítica

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Fechar os menores aprovados na crítica: sino coerente, tamanhos no padrão, conversa vazia, Esc da busca, ações do canal.

**Architecture:** Correções pontuais em componentes existentes, cada uma com teste; nenhuma tela nova.

**Tech Stack:** Laravel 13, Livewire 4.4, Flux 2 grátis, Alpine (build CSP), PHPUnit 12, `node --test`.

**Spec:** `docs/superpowers/specs/2026-11-30-ui-evolucao-design.md` (seção "Fatia 7: menores da crítica"). Levantamento:
`.superpowers/sdd/fatia6-7-levantamento.md` (seções 5–11).

## Global Constraints

- Branch `feat/ui-evolucao`; commits em português com prefixo e `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Nenhum menor fica para trás; `DESIGN.md` no mesmo commit quando mudar o que ele descreve; nada abaixo de 12 px; alvo ≥ 24 px;
  Alpine em build CSP; Postgres de teste na porta 5433, uma rodada por vez; Blade condensado: `caveman_retrieve` antes de editar.
- "Cada um conferido no código antes de corrigir" (spec): o que já estiver certo vira só teste de trava e nota no relatório.

Decisões da controladora (sem o dono, para conferir):
- "N novos" do sino passa a contar os itens da lista mostrada com o ponto de não lido; o número do botão do sino continua o total.
- A recuperação manual que não recupera nada mostra o resultado no próprio card do canal ("Nenhuma mensagem nova para recuperar."),
  sem alerta no sino.
- `text-[13px]` vira `text-sm` (14 px) em títulos e nomes e `text-xs` (12 px) em texto secundário; o `welcome.blade.php` (sem rota,
  mantido de propósito) segue a mesma regra.

## Review Focus

1. Sino com mais de 20 não lidos: "N novos" bate com os pontos visíveis, e o selo do botão continua o total (T1).
2. Esc com o foco fora da busca aberta (ex.: depois de clicar no fundo): a busca fecha (T3).
3. Ticket só com nota interna e sem mensagem: não mostra o estado vazio (a nota conta como conteúdo) (T3).
4. Desconectar pelo menu do card pede confirmação dizendo o que se perde e, ao cancelar, nada muda (T4).
5. Alvos ampliados não mudam o desenho (o hit-area cresce por padding/`min-h`, o texto e o ícone ficam onde estavam) (T2).

---

### Task 1: Sino coerente

**Files:**
- Modify: `app/Jobs/RecoverMessagesJob.php` (~85–87), `app/Livewire/Settings/Concerns/RecoversHistory.php` (~56),
  `app/Livewire/Alerts/Bell.php` (contagem "N novos"), `resources/views/livewire/alerts/bell.blade.php` (~23)
- Test: `tests/Feature/Recovery/RecoverMessagesJobTest.php`, `tests/Feature/Alertas/BellTest.php`, teste do card do canal

**Interfaces:**
- Produces: `RecoverMessagesJob` nunca notifica com 0 mensagens (o `notifyAlways` sai ou passa a significar "notificar mesmo com 0
  somente se houver algo"; escolha a forma mais simples e remova o que ficar sem uso). O botão "Recuperar mensagens" mostra no card o
  resultado da rodada manual (com 0: "Nenhuma mensagem nova para recuperar.").

- [ ] **Step 1: Testes que falham:** recuperação manual com 0 mensagens não cria notificação e o card mostra o texto; com 3 mensagens
  cria (como hoje); "N novos" = número de itens da lista com o ponto (25 não lidos de tipos diferentes → a lista mostra 20 e "20
  novos"; SLA repetido do mesmo ticket conta uma vez, como a lista); o selo do botão continua o total.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar.**
- [ ] **Step 4: Rodar e ver passar.**
- [ ] **Step 5: Commit** — `fix: sino só avisa recuperação com mensagem e conta os novos que mostra`

---

### Task 2: Tamanhos no padrão

**Files:**
- Modify: `resources/views/components/conversation-header-line.blade.php` (~13, protocolo com `tabindex`),
  `resources/views/livewire/automation/editor.blade.php` (~209 e ~263, checkboxes), as views com `text-[13px]`
  (`livewire/alerts/bell.blade.php:37`, `livewire/automation/index.blade.php:52`, `livewire/contacts/index.blade.php:53`,
  `livewire/settings/channel-card.blade.php:182,189`, `pages/auth/login.blade.php:5,35`, `welcome.blade.php:52`)
- Test: `tests/Unit/ViewConventionsTest.php` (regras novas), testes das telas tocadas

Protocolo: área de clique/foco ≥ 24 px de altura (`inline-flex min-h-6 items-center` ou padding equivalente) sem mudar o texto.
Checkboxes do editor: alvo ≥ 24×24 (rótulo clicável envolvendo, ou padding), a caixa visual pode continuar 16 px.
`text-[13px]` → `text-sm` em títulos/nomes (sino, Automação, Contatos, login :5) e `text-xs` no secundário; decidir caso a caso no
relatório (botões do QR do canal: `text-sm`).

- [ ] **Step 1: Testes que falham:** regra no `ViewConventionsTest` que proíbe `text-[13px]` em `resources/views`; protocolo do
  cabeçalho com `min-h-6`; checkboxes do editor com alvo ≥ 24 (classe no rótulo/caixa); testes atuais das telas passam.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar** e atualizar o `DESIGN.md` se ele citar 13 px.
- [ ] **Step 4: Rodar e ver passar**, mais `npm run build`.
- [ ] **Step 5: Commit** — `fix: alvos de 24 px e fim do texto de 13 px`

---

### Task 3: Conversa vazia e Esc da busca

**Files:**
- Modify: `resources/views/livewire/inbox/transcript.blade.php` (~20–39), `resources/js/command-palette.js` (~120–139)
- Test: `tests/Feature/Livewire/InboxTranscriptTest.php` (ou o teste do transcript), `tests/js/command-palette.test.mjs`

Conversa vazia: sem nenhuma linha na linha do tempo (mensagem ou nota), `<x-empty-state compact icon="chat-bubble-left-right"
title="Nenhuma mensagem neste atendimento ainda." />`. Esc: com a busca aberta, Esc fecha a busca mesmo com o foco fora dela (o sino,
se aberto, fecha junto, como já faz). Extraia a decisão para uma função pura testável em node se o arquivo ainda não tiver.

- [ ] **Step 1: Testes que falham:** ticket sem mensagem mostra o estado vazio; com só uma nota não mostra; com mensagem não mostra;
  node: Esc com a busca aberta e o alvo fora dela → fecha; Esc com a busca fechada → não faz nada.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar.**
- [ ] **Step 4: Rodar e ver passar**, mais `node --test tests/js` e `npm run build`.
- [ ] **Step 5: Commit** — `fix: conversa vazia com estado próprio e Esc fecha a busca de qualquer lugar`

---

### Task 4: Ações do canal e motivo no Histórico

**Files:**
- Modify: `resources/views/livewire/settings/channel-card.blade.php` (~91–148), `app/Livewire/Settings/ChannelCard.php` (se a
  confirmação nova precisar de ação `ask`)
- Test: o teste do card do canal (achar com `codegraph_explore` por `ChannelCard`), `tests/Feature/History/*` (motivo)

À vista no card: Reconectar (o botão de conectar, com o rótulo atual) e Importar agora. Num `flux:dropdown` "Mais opções" (botão com
`aria-label`): Desconectar, Desativar, Excluir sessão e Recuperar mensagens; as destrutivas (Desconectar, Desativar, Excluir sessão)
em `danger` e todas com confirmação que diz o que se perde, usando o mecanismo `ask` que o card já tem (Desconectar e Recuperar ainda
não têm). Textos da confirmação: Desconectar — "O WhatsApp para de receber e enviar mensagens até você conectar de novo."; Desativar e
Excluir sessão mantêm os atuais. Recuperar não é destrutiva: sem vermelho, sem confirmação. Apagar canal continua como está.
Histórico: o selo do motivo já existe (`history/index.blade.php` ~92–95); conferir e só acrescentar o teste de trava se faltar.

- [ ] **Step 1: Testes que falham:** à vista só Reconectar e Importar agora (e Reativar quando inativo); o menu tem as quatro ações;
  Desconectar pede confirmação com o texto e só desconecta ao confirmar; as destrutivas com `variant="danger"`; o Histórico mostra o
  motivo (manual e por inatividade) num selo.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar.**
- [ ] **Step 4: Rodar e ver passar.**
- [ ] **Step 5: Commit** — `fix: ações do canal num menu com confirmação e motivo no Histórico`

---

## Fim da fatia (e do branch)

Portão 7 completo como último passo; conferência final do `conferente-visual` do branch inteiro nas três resoluções e nos dois temas
(lista no plano de fechamento); revisão final do branch pelo `revisor-final` (opus) antes do PR.
