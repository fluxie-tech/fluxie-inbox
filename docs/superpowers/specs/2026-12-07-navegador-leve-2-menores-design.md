# Navegador leve 2: menores da leva (design curto)

Data: 07/12/2026. Branch `fix/navegador-leve-2-menores`, a partir da main 8c90d42a (parte 4 mergeada).
O dono pediu esta fatia "ao final da parte 4": os menores desta leva. Ele está ausente, e as decisões que seriam dele foram do
advisor, registradas em `.superpowers/sdd/navegador-leve-2/decisoes-advisor.md` (07/12, "fatia dos menores").

## Intenção
Fechar os achados menores que as partes 1b, 2, 3 e 4 deixaram em `docs/superpowers/menores-pendentes.md`, sem redesenho visual.
Cada entrada sai do arquivo no commit que a corrige.

## Metas
1. **Histórico em 360x800 com a ficha aberta: a página rola 25 px de lado.** Fazer encolher o contêiner que não encolhe
   (`components/conversation-header-line.blade.php`). Protocolo e telefone continuam sem corte.
2. **Aviso do composer com o canal fora.** Sai, pela regra do dono de 06/12: o aviso do WhatsApp fica só na faixa do topo. Antes,
   confirmar que a faixa aparece para todo papel que pode responder e que o composer não fica travado sem dizer por quê. Se uma das
   duas falhar, o aviso fica e o motivo vai para a entrada.
3. **Menu flutuante depois de Tab e blur.** Com o mouse parado na mesma bolha (`hoverId`), o menu não volta. Deve voltar sem
   piscar, também com o botão focado. Teste em `tests/js` falhando antes.
4. **Foco depois de Cancelar a edição.** Hoje cai no `body`; deve voltar à bolha (`focusBubble`). Teste em `tests/js`.
5. **Reenviar no 2º clique rápido.** Hoje aparece o aviso "Esta mensagem não pode ser reenviada". A correção é no servidor
   (`Inbox::resend`): fica em silêncio quando a mensagem saiu do estado de falha porque um reenvio já está em andamento. Uma mensagem
   que de fato não pode ser reenviada continua com o aviso.
6. **Botão mínimo da bolha no toque: 32x24, abaixo do alvo de 44 px.** Medir antes a área do `::after`. Aumentar só a área de
   toque, só com ponteiro grosso (`pointer: coarse`), sem mudar o desenho. Em 360 o botão cobre o rótulo "Você" acima da
   figurinha: corrigir só se um deslocamento para esse caso resolver; senão a entrada fica, com print para o dono.
7. **Erro de `idleMinutes` em dobro** (`settings/auto-close.blade.php`). Fica o do Flux, sai o `@error` manual.
8. **Salto de 30 px no "Ver anteriores".** Achar o nó que se move e aplicar ao morph do `.lead` a âncora de rolagem que o
   `loadOlder` já guarda. Sem mudar quando o separador de dia aparece.
9. **Menu aberto que fecha quando a própria página redesenha.** Depois do morph, reler a bolha-alvo pelo id: se ela ainda existe,
   o menu fica aberto; se sumiu, fecha. Nunca gravar `actionsOpen = false` no caminho.
10. **Anel de foco do cartão da Fila cortado dos lados.** Outline para dentro (`outline-offset` negativo). É acessibilidade, não
    redesenho.

## Fora (anti-metas)
- Nada mais antigo que esta leva: presença da equipe, arestas e ack HD ficam em `menores-pendentes`.
- **Hover com a mesma cor do cartão aberto:** fica. É igual à main e é escolha de design que vai ao relatório final ao dono.
- **"digitando…" num cartão que entra no meio de um redesenho:** fica documentado. Já era assim antes da parte 4.
- Nenhuma mudança de layout, cor ou tipografia além do pedido acima.

## Restrições
- Os marcadores de morph seguem ligados. Alpine no subset CSP.
- Itens 8 e 9: uma rodada de implementador cada. Se a correção pedir mudança estrutural (outro componente, mudar o desenho das
  páginas), parar e deixar a entrada documentada com o motivo.
- O que muda comportamento tem TDD (PHP ou `tests/js`). O DESIGN.md muda junto, quando ele descreve o comportamento.
- Conferência visual: as cinco resoluções (720p, 1080p, 2K, 390x844, 360x800) só para os itens 1 e 6; os outros, 1080p.

## Abordagens
- **A. Uma fatia, tarefas por área** (Blade/CSS; JS do menu; servidor do Reenviar; rolagem e morph das páginas), cada uma com
  revisão. **Escolhida:** os itens são independentes e pequenos, e agrupar por arquivo evita conflito entre implementadores
  sequenciais.
- **B. Um PR por menor.** Dez PRs, dez rcs e dez rodadas no staging para mudanças de poucas linhas: custo alto sem ganho.
- **C. Só os baratos agora, 8 e 9 depois.** O dono pediu os menores da leva. O limite de uma rodada nos itens 8 e 9 já protege
  contra o custo alto.

## Para quem constrói
A ordem das tarefas e os testes exatos. A posição do item 6 vem da medida. Onde o item 2 confere a faixa:
`livewire/alerts/banner.blade.php` e os papéis vêm de `ChannelAlerts`.
