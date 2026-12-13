# Arquivo: Fila com FLIP (13/12/2026)

Segunda rodada depois das microinterações (`../2026-12-microinteracoes/`). Resolve dois pendentes: o clique perdido na Fila durante a View Transition (agora FLIP, `resources/js/queue-flip.js` e `flip.js`) e o erro "Escolha o setor." que não sumia ao escolher (Nova conversa com `wire:model.live` e `resetValidation`).

Medido no dev com ~173 cards (Lab): toast do Encerrar de 1,9–2,5 s para 0,24–0,43 s; tarefa longa do Encerrar de 666–792 ms para 361–454 ms; nenhum clique perdido com Slow 4G e CPU 4x.

Fica com o dono: leitor de tela real e iPhone/Safari (o dono testa e dá retorno). Fora desta rodada: o morph da Fila com muitos cards (resposta de ~1,27 MB sem compressão no dev; ~39 KB gzip no staging) domina a tarefa longa de cada ação e pede passada própria.
