# Editar mensagem dá "página expirou" (419)

**Causa (systematic-debugging):** o Salvar da edição fica na bolha, que desde o #200 mora num `TranscriptPage`. O Alpine (build CSP)
chama `saveEdit()` com `this` no escopo do botão, e o `$wire` dele é o da página; `this.$wire.$parent` vira o `Transcript`, que não
tem `editMessage`. Em produção o Livewire responde 419 vazio ao `MethodNotFoundException` e o navegador pergunta se quer recarregar.

**Correção:** as ações da bolha (reagir, responder, editar, apagar) acham o `Inbox` pelo `$wire` guardado no `init()` do menu
(roda na raiz do `x-data`, onde o `$wire` é o Transcript), nunca pelo elemento do evento. `$root` não serve: o Livewire registra
`[wire:id]` como raiz do Alpine, e de dentro da bolha ele é a página.

## Tarefa única
1. RED: teste em `tests/js/conversation-context-menu.test.mjs`: Salvar com o `$wire` do evento sendo a página chama o Inbox.
2. GREEN: `init()` que guarda `inbox()` em `resources/js/conversation-context-menu.js` e as quatro chamadas por ele; testes que simulavam
   `$wire.$parent` passam a simular a raiz.
3. `node --test tests/js`, `npm run build`; conferência no navegador local (editar e salvar sem aviso).
