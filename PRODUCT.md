# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

Pequenas e médias empresas brasileiras que atendem clientes pelo WhatsApp e instalam o sistema no próprio servidor. A Dimetal
(distribuidora) é o primeiro cliente e usa em produção com número real desde 27/11/2026; o produto é feito para outras empresas.

Três papéis, com o mesmo painel:

- **Atendente:** usa o dia todo, no computador e no celular, sem perfil técnico. Trabalho: pegar a conversa da fila do setor, responder rápido,
  transferir ou encerrar sem perder cliente.
- **Supervisor:** acompanha SLA e equipe, redistribui conversas, mantém respostas rápidas, etiquetas e a Automação, lê relatórios e
  auditoria.
- **Administrador:** dono da instalação. Configura canais (QR do WhatsApp), setores, horário, empresa, usuários, backup e restauração,
  atualização pelo app.

## Product Purpose

Central de atendimento por WhatsApp: fila por setor, tickets com protocolo, transferência entre atendentes, notas privadas,
automação sem código (fluxo determinístico com editor visual), SLA, relatórios, auditoria e backup/restauração pela própria tela.
Sucesso: nenhum cliente esquecido na fila, atendente respondendo sem atrito e o supervisor sabendo quem está atrasado.

## Positioning

- **Self-hosted, dados na casa:** roda no servidor da empresa (Coolify), com backup e restauração pela tela. Não é SaaS.
- **WhatsApp sem API oficial:** WAHA com o número próprio da empresa, sem custo por conversa da Meta.
- **Simples para atendente leigo:** quem usa o dia todo não é técnico; sem jargão, poucos cliques.
- **Controle do supervisor no centro:** SLA, auditoria imutável e relatórios são o núcleo, não extras.

## Operating Context

- Uso longo, o expediente inteiro, no computador e no celular. Referências: 720p, 1080p e 2K no desktop e 390 px no celular, onde o Inbox anda
  em passos (Fila, conversa, detalhes em folha; `DESIGN.md`, seção Layout).
- Tempo real no painel (Reverb): mensagens, selos da fila, sino de alertas.
- Instalação por terceiros: Coolify v4, código de instalação, primeiros passos (empresa, segmento, canal). Atualização por Release,
  pelo botão do app.
- Templates de Automação por segmento; hoje só "Distribuidora".

## Capabilities and Constraints

- Interface toda em português do Brasil.
- Terminologia: "Automação" (nunca "Bot" na interface; no código segue `bot`), "Fila", "Histórico", "Contatos", "Relatórios",
  "Auditoria", "Configuração", "protocolo", "setor", "etiqueta", "resposta rápida", "nota privada". Nas telas do atendente, "conversa" (nunca "ticket") e "atrasada" (nunca "SLA estourado").
- Stack fixa: Laravel 13, Livewire 4, Flux 2 (versão grátis antes de componente próprio), Tailwind 4, PostgreSQL, Redis.
- Política de segurança de conteúdo (CSP) ativa; nada de chamada a serviço de terceiros sem decisão do dono.
- Regras de botão em `docs/ui-botoes.md`: `danger` e vermelho só para ação destrutiva, SLA estourado e erro.
- IA: depois da v1; ainda não existe no código. Regras e o mapa de onde ela encaixa: `docs/automacao-e-ia.md`. Avisar o cliente de que
  fala com IA é decisão em aberto.
- Em aberto: outros segmentos além de Distribuidora.

## Brand Commitments

- Nome: **Fluxie Inbox**. Licença MIT.
- Voz: português direto e simples, sem termo técnico em tela de atendente; confirmações dizem o que se perde ("Isso não pode ser
  desfeito").

## Evidence on Hand

- Uso real: Dimetal em produção (instância `fluxie-inbox`/production).
- Auditoria de UX de 14/11/2026: `docs/arquivo/2026-12-redesenho/ux-audit/2026-11-14-ux-audit.md` (nota 58/85, personas provisórias, prioridades).
- Capturas de tela do painel na raiz do repositório (`Captura de tela 2026-11-*.png`).
- Não existem: depoimentos, estudos de caso, números de clientes, preços. Não inventar.

## Product Principles

1. **A fila não esquece ninguém.** Toda decisão de tela serve para nenhum cliente ficar sem resposta: estado e espera sempre visíveis.
2. **Atendente primeiro na velocidade, supervisor primeiro no controle.** O que o atendente faz o dia todo tem o caminho mais curto;
   o que o supervisor precisa ver não fica escondido em Configuração.
3. **Linguagem de quem atende, não de quem programa.**
4. **Os dados são da empresa.** Nada sai do servidor sem pedido; backup, restauração e auditoria são parte do produto.
5. **Sinal, não ruído.** Alertas, cores fortes e confirmações só quando mudam o que a pessoa vai fazer.

## Accessibility & Inclusion

Meta WCAG 2.2 AA, no desktop e no celular. Mínimos: texto de 12 px, alvo de 24 px no mouse e de 44 px no toque, foco visível, nome
acessível em todo controle de ícone, e estado nunca só por cor (ícone, texto ou controle visível, também no alto contraste). Os padrões
estão em `DESIGN.md`, seção Acessibilidade.
