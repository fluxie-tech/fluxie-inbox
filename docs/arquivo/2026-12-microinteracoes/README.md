# Arquivo: microinterações (13/12/2026)

Primeiro processo com o fluxo do agent-skills (`/especificar` → `/planejar` → `/construir auto`). `SPEC.md`, `plan.md` e `todo.md` saíram da raiz e de `tasks/` ao fim do processo; o próximo começa do zero.

Entregue nas PRs #232, #233, #234, #235, #237 e #238 (mais a #236, régua do PHPMD). Staging em v0.12.0-rc.6, conferido. Produção segue na v0.11.0 até o dono pedir a v0.12.0.

Escopo: 12 dos 24 itens do pedido (01, 02, 03, 07, 09, 10, 12, 13, 14, 16, 17, 24); os outros 12 ficaram fora por mudarem design ou função. Onde cada padrão vive: `DESIGN.md` › Motion.

Ficou em aberto:
- A Fila usa View Transitions: durante ~200 ms de animação um clique pode não chegar à página (o navegador não entrega o clique durante a transição). Aceito pelo dono e em observação no staging; Setores e Motivos usam FLIP por isso.
- Nova conversa: depois de escolher o setor, o erro "Escolha o setor." fica visível até o próximo envio (o select não é `.live`; comportamento anterior).
- Não verificados: leitor de tela real (NVDA/TalkBack), iPhone/Safari, aba em segundo plano e tempo real com duas abas, slide de abrir a conversa com a latência de produção.
