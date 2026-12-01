# Tela de reinício (design curto)

Pedido do dono em 01/12/2026; caminho A escolhido na conversa do portão 1.

## Por quê

No Atualizar (ou num reinício do Coolify) o contêiner some por alguns minutos. Em qualquer tela aberta, a próxima chamada do
Livewire recebe o "404 page not found" do proxy e o navegador mostra o modal de erro do Livewire (janela branca, print do dono de
30/11 na Fila). Só a tela Sistema trata isso hoje (`resources/js/system-update.js`, faixa `data-update-lost`).

## Metas, não metas e anti-metas

- Meta: em qualquer tela logada, no lugar do modal de erro, um aviso calmo no estilo do app (claro e escuro), e a página recarrega
  sozinha quando o sistema voltar.
- Não meta: F5 ou link aberto no meio do reinício (quem responde é o proxy, fora do app); página de manutenção do Coolify (B).
- Anti-meta: o aviso aparecer num erro de verdade do app (um 404 de ticket que sumiu, um 500) e esconder o erro.
- Anti-meta: recarregar em loop.

## Approaches

- **A, escolhida: no app, em todas as telas.** Interceptador global do Livewire 4.4 (`Livewire.interceptRequest` → `onError`
  com `preventDefault`), aviso por cima da tela e consulta ao `/up` até responder, então recarrega.
- B: página de manutenção/erro do proxy do Coolify. Cobre o F5, mas é configuração manual por servidor, fora do app, e não recarrega.
- C: A + B como opcional no guia de instalação. Dono preferiu só A.

## O que foi decidido

- Vale em todas as telas logadas (um script global), e substitui o tratamento só da tela Sistema (some a faixa `data-update-lost`;
  a tela Sistema passa a usar o mesmo aviso).
- Conta como "o sistema está subindo": falha de rede (status 0), 502, 503, 504, e 404 **só quando não é resposta do app**
  (o 404 do proxy vem em `text/plain`; o do app vem em HTML/JSON). Qualquer outro erro segue com o comportamento atual do Livewire.
- Aviso: camada por cima da tela inteira, com o fundo da página escurecido/borrado, um cartão central com spinner e o texto
  "Reiniciando o sistema. A página volta sozinha." Tokens do `DESIGN.md`, `role="status"`/`aria-live="polite"`, sem botão.
- Enquanto o aviso está à vista, o navegador consulta `/up` a cada 3 s (`cache: 'no-store'`); com 200, `location.reload()` uma vez.
- Corrige junto a área branca vista em 01/12 durante o reinício na tela Sistema (investigar a causa antes de corrigir).

## Restrições

- Alpine/JS em build CSP (nada de `eval`, nada de estilo inline que a CSP bloqueie); a regra de decisão ("está subindo?") como função
  pura testada em `node --test`.
- Nada abaixo de 12 px; `DESIGN.md` no mesmo commit se ele descrever o tratamento atual.

## Fica para o builder

Nome e lugar do script e do componente Blade do aviso (no layout logado), o teste de navegador/feature que prova o aviso no lugar do
modal, a investigação da área branca.
