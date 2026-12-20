# Plano (UX): melhorias de UX no celular, painel e Relatórios

Escopo: 43 itens marcados como Quero na página da varredura. Os 10 marcados como Talvez ficam para decidir depois. Uma PR por fatia, cada uma testada no app local (390 e 1440 px) e com `composer check:task`.

## Fase 1: celular (a prioridade que você escolheu)
1. **Casca do iPhone.** Itens: ios-doc-rola, ios-zoom-16, ios-safe-top, ios-pwa.
   - Confirmado: você contou que, ao puxar a tela para baixo de novo, o site se encaixa. Isso bate com a causa 1, a página inteira rolando por trás da conversa.
   - O que muda: o corpo passa a usar altura dvh com a rolagem travada, as listas e folhas ganham `overscroll-behavior: contain`, os campos ficam com 16 px no toque, entra a área segura do topo e uma dica de instalar na tela inicial.
   - Pronto quando: no seu iPhone o cabeçalho não some mais ao rolar.
2. **Teclado (ios-teclado).** Ajuste pelo `visualViewport`, só se a fatia 1 não resolver no aparelho.
3. **Compositor.** Itens: comp-max-h, comp-largura, comp-abas, comp-accept, comp-voz-safari.
   - O que muda: campo com altura máxima e contador, um botão "+" único, interruptor de nota na linha do campo, image/* no anexo e o microfone escondido quando o navegador não grava.
   - Você está no iOS 27.4 beta: antes de mexer, confiro se esse Safari já grava em WebM.
4. **Conversa.** Itens: conv-bolha, conv-ir-fim, conv-novas, conv-dia, conv-foco, conv-swipe.
5. **Card e cabeçalho da Fila.** Itens: fila-card, fila-fab, fila-icones, fila-alto, fila-canal, fila-negrito, comp-rascunho.
- **Ponto de controle:** pré-release (rc) no staging, você testa no iPhone e só então sigo.

## Fase 2: painel, alertas e menu
6. **Painel, ajustes rápidos.** Itens: det-obs, det-sla, det-dup, det-termo, det-anteriores.
7. **Painel, reorganização.** Itens: det-etiquetas (uma seção com dois grupos) e det-folha (cabeçalho com nome e X, ações embaixo).
8. **Alertas.** Itens: al-sla-link, al-whats, al-toast-tema.
9. **Menu.** Itens: menu-mais, menu-ipad, menu-config.

## Fase 3: Relatórios, com os gráficos próprios
10. **Ajustes do que já existe.** Itens: rel-link (abrir a conversa), rel-cartoes, rel-tendencia.
11. **Gráficos.** Itens: rel-atendente (tabela e gráfico juntos), rel-heatmap (toque e celular), rel-motivos, rel-etiquetas (inclui canal).

## Para decidir depois da Fase 1 (Talvez)
comp-variaveis, det-inline, fila-filtros, fila-gestos, fila-adiar, rel-periodo, rel-resolucao, rel-volume, rel-automacao, rel-reabertura.

## Fora desta rodada (Não)
fila-resumo, fila-lote, al-sino, menu-papel, rel-csv, rel-drill.

## Regras
- DESIGN.md é atualizado em toda fatia que muda layout.
- Os testes cobrem o comportamento, não o texto exato, para a suíte não ficar frágil.
- Produção não entra: o caminho é staging e rc.
- Aprovado em 20/12/2026. Tarefas em `tasks/todo-ux.md`. O `tasks/plan.md` é de outro trabalho (ramos e mutação).

## Pedido do dono durante a fatia 1
- A dica de instalar vale também para o Chrome do Android (botão "Instalar o app").
