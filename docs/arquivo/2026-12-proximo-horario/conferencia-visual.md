# Conferência visual: {{proximo_horario}} no staging (0.12.2-rc.1)

Data: 14/12/2026. Chrome via MCP chrome-devtools, sessão admin. Nada foi salvo nem alterado (simulador só leitura; o tema claro/escuro foi alternado só na classe da página, sem persistir). Capturas em C:\Projetos\chatbot\tasks\capturas-proximo-horario\.

Consultas ao CodeGraph: `codegraph explore "Responder até SLA prazo conversa detalhe resumo proximo_horario"` (sem trecho útil); o resto veio de grep em blade e leitura de BusinessHours::whenLabel (BusinessHours.php:103), ticket-details.blade.php:65-73 e summary.blade.php:12-20.

## Premissa do pedido que não bate com o staging

Feriados: 15/12 a 23/12, 25/12, 26/12 a 30/12, 01/01 a 04/01 estão com "A empresa fecha" ligado, mas **24/12 (Véspera de Natal, à tarde) e 31/12 (Véspera de Ano-Novo, à tarde) estão com "A empresa fecha" desligado**. Por isso a próxima abertura real é **quinta-feira, 24/12, às 8h**, não terça 05/01. O app mostra 24/12, o que está correto para esses dados. O caso "terça-feira, 5/1, às 8h" não pôde ser conferido sem editar feriados (proibido). O formato com data para 10 dias à frente ("quinta-feira, 24/12, às 8h") foi confirmado.

## 1. Automação (editor, simulador)

Passou (1280, claro e escuro):
- Automação "Atendimento padrão" (/automacao/1) > Testar > Agora: "Fora do expediente". Mensagem: "Nosso horário de atendimento é de segunda a sexta, das 8h às 18h. Retornamos quinta-feira, 24/12, às 8h e você já está na fila para ser atendido." Não está vazio e traz a data. Capturas: auto-1280-light-sim.png, auto-1280-test.png (escuro; sem a mensagem de fila a conferir além dessa).
- Sem rolagem horizontal (scrollWidth 1280). Fonte Onest. Vocabulário "Automação" correto.
- Teclado no painel: Tab percorre select, Reiniciar, depois sai do painel (Simular silêncio, Resposta e Enviar ficam desabilitados após o desfecho); foco com outline sólido de 2 px (rgb 20,80,171) visível em todos. Alvos do painel: Fechar 55x24, Reiniciar 66x24, Simular silêncio 105x24 (no limite de 24 px, passa).
- Atenção: uma leitura isolada do "Pular para o conteúdo" mostrou outline none no primeiro instante e solid 2px na leitura seguinte; tratei como transição, não falha.

Não aplicável em 390 px: a tela mostra "A Automação abre só no computador" (por desenho). Captura: auto-390-dark.png. Claro não capturado em 390 pelo mesmo motivo.

## 2. Configuração > Horário e SLA (prévia)

Passou (1280 e 390, claro e escuro): "Prévia agora" = "Olá! Recebemos sua mensagem. Nosso atendimento funciona de segunda a sexta, das 8h às 18h . Assim que estivermos de volta, um de nossos atendentes responde você. Voltamos quinta-feira, 24/12, às 8h." Em 390 não há rolagem horizontal (scrollWidth 390) e o texto quebra bem. Capturas: horario-1280-dark/light.png, horario-390-dark/light.png.
Observação menor, não é bug do código: o texto padrão do staging tem espaço antes do ponto ("{{horario}} ."), então a prévia mostra "18h ." É conteúdo do staging.

## 3. Inbox

Não deu para ver "Responder até …" (prazo futuro): no staging, dos 82 aguardando, 81 estão "SLA estourado" e o único restante (ticket 14) não tem prazo de SLA (sem a linha details-sla). Todos os tickets de carga são antigos. Não criei nem alterei chamado.
O que se viu, pelo mesmo whenLabel (caminho "Venceu"/"SLA estourado: venceu"):
- Detalhe (ticket 19, Carga 004, 8 d de espera): "SLA estourado: venceu domingo, 6/12, às 10h46" (data presente por ser 7+ dias). 1280 claro/escuro e 390 claro/escuro (folha de detalhes). Linha de 16 px de altura, 358 px de largura em 390, sem estouro (scrollWidth 390). Capturas: inbox-detalhe-1280-dark/light.png, inbox-detalhe-390-dark/light.png.
- Resumo da fila (/inbox sem conversa, só no desktop): "Próximo a atender 2026-900090 · Carga 090 / Venceu domingo, 6/12, às 7h54". 1280 claro e escuro (inbox-resumo-1280-dark/light.png). Em 390 o resumo não aparece (a lista ocupa a tela), então não foi conferido.
- Não vi um "domingo" como problema: o vencimento no domingo vem do dado semeado, não do cálculo.
- O ramo "Responder até" (futuro) fica coberto só por leitura do código (ticket-details.blade.php:71, summary.blade.php:17), não pelo navegador.

## Transversais

- Console (todas as telas): sem erro. Avisos: "AudioContext was not allowed to start" (app inteiro, preexistente, som do alerta) e issues de DevTools (campo sem id/name, 6; sem autocomplete, 2; recurso obsoleto, 1). Nada novo ligado à correção.
- Reduced motion (390, reduce): 0 animações em execução após assentar. Passou.
- Alvos em 390: só os links "Pular para…" (1x1, só aparecem com foco) e as abas "Mensagem" (96x42) e "Nota privada" (129x42) do compositor ficam abaixo de 44 px (2 px a menos); acima de 24 px, então passa o AA, falha o alvo de toque de 44 px. Fora do escopo da correção.
- Tema escuro/claro: o tema segue a classe da página, não o prefers-color-scheme emulado; usei a classe.
- Capturas de 390 px às vezes demoraram minutos ou deram timeout do protocolo após trocar o tema (ferramenta, não o app); repeti até sair.

## Resumo
Passou: automação (fora do expediente), prévia do Horário e SLA, data em prazo vencido 7+ dias (detalhe e resumo), sem estouro em 390, console sem erro, reduced-motion.
Falhou: nada ligado à correção.
Não conferido: "terça-feira, 5/1, às 8h" (24/12 e 31/12 não fecham no staging; resultado real é quinta 24/12); "Responder até …" futuro no detalhe e no resumo (sem chamado com prazo futuro); editor da Automação em 390 (não abre no celular); resumo da fila em 390.
