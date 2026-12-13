# SPEC: Microinterações (movimento sem mudar o design)

Status: aprovado (13/12/2026, o dono rodou /planejar)
Origem: pedido do dono de 13/12/2026 ("Revisão de Microinterações — 24 itens"), auditoria em `docs/` não versionada (scratchpad `micro/`).

## 1. Objetivo

O app parece "parado": botões não reagem, abas pulam, números trocam secos e itens somem de uma vez. O objetivo é dar movimento e retorno a quem atende (atendente, supervisor, admin) **sem mudar layout, cores, tipografia nem o que cada tela faz**. A única exceção aprovada é o item 17, que acrescenta a lista de requisitos ao vivo.

Princípios (valem para todo item):
- O design fica idêntico antes e depois. Só mudam movimento, retorno e transição.
- Com `prefers-reduced-motion`, o movimento cai para nada ou para um fade curto, mas o retorno funcional (estado, foco, texto) continua.
- 60 fps, sem layout shift; animar só `transform` e `opacity` (o `clip-path` do tema é a exceção, via View Transitions).
- Toda animação pode ser interrompida e retoma do estado atual; nenhuma trava clique, tecla ou rolagem (item 12, regra global).
- Funciona com mouse, toque e teclado. Nada novo depende de hover.
- Sem biblioteca nova: CSS, View Transitions nativas, `wire:transition` do Livewire e Alpine (build CSP: expressão de evento sem `;`).

### Escopo (decisões do dono, 13/12)

| # | Item | Decisão | Onde |
|---|---|---|---|
| 01 | Botão pressionado | Entra, adaptado | Todo `flux:button`: hoje desce 1 px; passa a `scale(.96)` e volta com `--ease-spring` |
| 02 | Indicador de aba | Entra, adaptado | Abas segmentadas: Fila (Todos/Meus/...), período de Relatórios, Densidade. As abas da Auditoria são links (página inteira) e ficam fora |
| 03 | Contador | Entra, **também nos selos** | Cartões de métrica (`x-stat`: Relatórios, Equipe), selo de não lidas, selo de SLA, sino. O "(N)" do título da aba não anima (é texto do navegador) |
| 07 | Ícone que muda de forma | Entra, adaptado | Chevron do menu de grupos (navlist), `disclosure` e `chart-table` (já giram; padronizar o token). Não há menu→X nem olho de senha no app |
| 09 | Direção do slide | Entra | Os 3 passos do primeiro acesso; no celular, Fila → conversa → detalhes (o voltar desliza ao contrário) |
| 10 | Reordenar com movimento | Entra, **em tudo** | Fila (qualquer mudança de ordem, inclusive em tempo real), Setores e Motivos de encerramento (subir/descer) |
| 12 | Interromper | Entra (regra global e de QA) | Todos os itens |
| 13 | Desfazer animado | Entra | Transferir e encerrar (toast Desfazer), nota apagada, etiqueta removida: o item sai e volta para o mesmo lugar |
| 14 | Troca de tema | Entra | Claro/escuro: revela em círculo a partir do botão clicado. Cor do sistema (Empresa): fade curto |
| 16 | Esqueleto → conteúdo | Entra | `loading-region`, `conversation-skeleton`, canvas da Automação: fade com o mesmo tamanho |
| 17 | Retorno do campo | Entra, **com lista ao vivo** (texto e função novos aprovados) | Senha (Segurança, usuário novo, redefinir senha): requisitos marcando enquanto digita, iguais à regra do servidor; telefone em Nova conversa: aviso de formato ao vivo; o erro que já existe entra com movimento e sem empurrar o layout |
| 24 | Vazio entrando | Entra, **em tudo** | Fila, busca sem resultado, filtros: o último item colapsa (200 ms) e o vazio sobe (220 ms) |
| 04, 05, 06, 08, 11, 15, 18, 19, 20, 21, 22, 23 | — | **Fora** | Mudariam design ou função, ou não existem no app (auditoria, 13/12) |

## 2. Mapa de capacidades e ordem

| Id | Módulo | Itens | Depende de |
|---|---|---|---|
| M0 | Tokens de movimento: `--duration-fast` (150–220), `--duration-medium` (220–360), `--ease-out` (o atual), `--ease-spring` (CSS `linear()`); a regra global de reduced-motion revisada | Fase 2, 12 | — |
| M1 | Toque e forma: botão, chevrons | 01, 07 | M0 |
| M2 | Abas: pílula que desliza (componente/diretiva única, reaproveitada nas três) | 02 | M0 |
| M3 | Números: contador reutilizável (`tabular-nums`; leitor de tela lê só o valor final) | 03 | M0 |
| M4 | Carregamento: esqueleto com fade | 16 | M0 |
| M5 | Listas: View Transitions liberadas em toda mudança da Fila e nas listas ordenáveis; saída e volta do Desfazer; vazio entrando | 10, 13, 24 | M0, M4 |
| M6 | Navegação: direção do slide (primeiro acesso e celular) | 09 | M0 |
| M7 | Tema: círculo no claro/escuro, fade na cor | 14 | M0 |
| M8 | Campos: requisitos de senha ao vivo (a regra vem do servidor, uma fonte só), formato do telefone, erro animado | 17 | M0 |

Ordem P0 do pedido, adaptada ao escopo: M0 → M1 → M2 → M4 → M5 → M6 → M8; depois M3 e M7.

### Critérios de aceite (por módulo)
- **M0:** os tokens ficam em `resources/css/app.css` e nenhum componente usa duração ou easing soltos; no máximo 2 easings.
- **M1:** todo botão encolhe e volta ao clicar, ao tocar e no Enter/Espaço; um clique rápido repetido não acumula escala.
- **M2:** o indicador desliza entre as abas sem saltar; trocar de aba rápido (3 cliques em 300 ms) termina na última aba sem tremer; com teclado, as setas movem o indicador.
- **M3:** o número conta até o valor novo em até 360 ms, sem a largura tremer; o leitor de tela anuncia uma vez só, o valor final; 99+ e 9+ continuam valendo.
- **M4:** o esqueleto some com fade para o conteúdo nos mesmos limites; CLS 0 medido no Chrome.
- **M5:**
  - Encerrar, transferir, Desfazer, reabrir, mudança de ordem e chegada em tempo real fazem o card se mover para o lugar novo (não pular).
  - O Desfazer devolve o item ao mesmo lugar com o movimento inverso.
  - O último card colapsa e o vazio sobe.
  - Muitas mudanças de uma vez não travam a rolagem, e uma lista longa (200 cards) fica em 60 fps.
  - Nada anima com a aba do navegador escondida.
- **M6:**
  - No primeiro acesso, avançar entra da direita e voltar entra da esquerda.
  - No celular, abrir a conversa entra da direita, e o voltar (botão ou gesto) sai para a direita.
  - O arraste das folhas que já existe continua igual.
- **M7:**
  - O tema novo se revela em círculo a partir do botão clicado; pelo teclado, o círculo nasce do centro do botão.
  - A cor do sistema troca com um fade.
  - Sem suporte a View Transitions, a troca é seca (como hoje).
- **M8:**
  - Os requisitos de senha marcam enquanto a pessoa digita e são exatamente os do servidor (produção: 12 caracteres, maiúscula e minúscula, letra, número, símbolo; fora da produção, os que valerem). O servidor continua validando.
  - O telefone avisa o formato ao vivo.
  - Mensagens anunciadas a quem usa leitor de tela sem repetir a cada tecla (`aria-live="polite"`, uma vez por mudança de estado).

## 3. Comandos

- Testes PHP: `php artisan test --parallel` (filtro por módulo: `--filter`)
- Testes JS: `node --test tests/js`
- Estático: `vendor/bin/phpstan analyse`, `vendor/bin/pint --test`
- Build: `npm run build` (só no fim; com o Vite dev ligado, quebra o HMR)
- Dev: `composer run dev` (com `DB_DATABASE=fluxie_dev DB_USERNAME=fluxie DB_PASSWORD=secret`)

## 4. Estrutura do projeto (onde cada coisa vive)

- Tokens e regras de movimento: `resources/css/app.css` (seção de tokens, linhas ~67–70; reduced-motion ~649–671; View Transitions ~673–693).
- Comportamentos JS reutilizáveis: `resources/js/` (um arquivo por padrão, ex.: `tab-indicator.js`, `count-to.js`, `theme-reveal.js`, `password-rules.js`), registrados como diretiva/`Alpine.data` (build CSP).
- Componentes Blade: `resources/views/components/` (`stat`, `unread-badge`, `loading-region`, `empty-state`, `disclosure`).
- Liberação das View Transitions no servidor: `app/Livewire/Inbox/Queue.php` (`skipTransition`), `Inbox.php`, `Transcript.php`, `TranscriptPage.php`.
- Regras de senha: `app/Providers/AppServiceProvider.php` (`Password::defaults`); a lista ao vivo lê essa mesma regra.
- Documentação: seção "Movimento" do `DESIGN.md` (tokens, onde cada padrão vive, como reutilizar). Não haverá `MICROINTERACTIONS.md`.

## 5. Estilo de código

- Siga o `CONSTRAINTS.md` e o padrão existente: `wire:transition` e View Transitions como já usados na Fila e na conversa; Alpine no build CSP (uma instrução por expressão de evento; lógica em `Alpine.data`).
- Um padrão = um arquivo/componente reaproveitado; nada de lógica de animação copiada por tela.
- Duração e easing só por token. Animar `transform`/`opacity`.
- Comentário só para o "porquê" que o código não mostra.

## 6. Estratégia de testes

- **PHP (comportamento):** a liberação das View Transitions muda o que o servidor faz (`skipTransition`). Testar por estado: em quais ações o componente pula ou não a transição, com data provider pelas ações. A regra de senha exposta à tela é a mesma do servidor; um cenário por ambiente (produção e fora dela).
- **JS (`tests/js`, `node --test`):** lógica pura, com data provider: interpolação do contador (início, fim, 99+, valor que muda no meio da contagem = retarget), direção do slide (avançar ou voltar), cálculo da origem do círculo (mouse ou teclado), avaliação dos requisitos de senha e do formato do telefone.
- **Sem teste de CSS nem de marcação** (`CONSTRAINTS.md`). O movimento é conferido no Chrome pelo `conferente-visual`, por item, em seis situações:
  1. normal;
  2. com reduced-motion;
  3. em lista longa;
  4. a 390 e a 1280 px;
  5. só com teclado;
  6. interrompendo no meio.
- Desempenho: o `auditor-desempenho` mede a Fila com 200 cards e chegada em tempo real (FPS, sem long task acima de 50 ms causada pela animação) e o CLS do esqueleto.

## 7. Limites

**Sempre:**
- reduced-motion respeitado;
- foco visível;
- alvos de 44 px no toque;
- `CONSTRAINTS.md` sem afrouxar;
- conferir no Chrome antes do merge.

**Perguntar antes:**
- qualquer mudança visual de design (cor, espaço, tipografia, layout);
- texto novo além do item 17;
- qualquer lib JS nova;
- mexer no arraste das folhas ou no canvas da Automação.

**Nunca:**
- animação que trave input;
- animar `width`, `height` ou `top` em lista;
- remover o retorno funcional no reduced-motion;
- os 12 itens fora do escopo.

## Riscos conhecidos

- **Item 10 "em tudo":** em tempo real, a Fila vai se mover sozinha. Mitigação: não animar com a aba escondida; se muitos cards mudarem ao mesmo tempo (ex.: mais de 20), trocar sem animar. O auditor de desempenho mede.
- **View Transitions:** a Fila e a conversa já usam nomes próprios, e a troca de tema usa a raiz. As duas não podem se atrapalhar: a troca de tema espera a da lista terminar, ou cancela.
- **Morph do Livewire:** pode desfazer estilo inline de animação. Por isso as animações ficam em classes e atributos que o morph preserva (`wire:ignore` só onde for preciso).
- **Contador nos selos:** um número contando pode ser lido várias vezes pelo leitor de tela. Por isso só o valor final vai para a árvore de acessibilidade.
