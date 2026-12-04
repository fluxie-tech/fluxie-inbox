# Envio repetido não sai em dobro — design curto

Aprovado pelo dono em 03/12/2026 (caminho "ignorar o repetido", só o envio ao cliente). Origem: F1 de
`docs/superpowers/menores-pendentes.md`.

## Por quê

Quando a resposta do `send` chega cortada depois de o servidor já ter enviado, a proteção do `fetch` (#191) transforma a falha em erro: o
texto volta ao campo e aparece o aviso genérico "A ação não terminou. Tente de novo.". Um novo Enter grava e manda a mesma mensagem outra
vez ao cliente; o `ConcurrentReply` ignora mensagens da própria pessoa e não pergunta nada.

## Objetivo, não objetivos

- **Objetivo:** o mesmo envio repetido depois de uma falha não sai duas vezes. O campo é limpo e a pessoa vê "Essa mensagem já tinha saído.".
- **Não objetivos:** nota interna (`saveNote`), áudio gravado (`sendVoice`), mudar o aviso genérico de falha.
- **Anti-objetivo:** bloquear repetição de propósito ("ok" duas vezes em envios separados que deram certo).

## Approaches

1. **Código por envio, conferido no servidor (escolhido).** O navegador gera um código para cada envio e o reaproveita só quando repete o
   mesmo envio depois de uma falha; o servidor anota o código e ignora a segunda chegada. Resolve sem depender de a pessoa ler aviso.
2. **Só um aviso específico na falha** ("confira na conversa antes de mandar de novo"): barato, mas a duplicação continua possível.
3. **Os dois juntos:** o aviso extra pouco acrescenta, porque o próximo Enter já explica.
4. Descartado: bloquear "mesmo texto, mesma pessoa, poucos minutos" no servidor (fere o anti-objetivo).

## Design

- **Navegador (`resources/js/composer-mode.js`):** o `submit` do modo Responder manda um código (`crypto.randomUUID()`) como terceiro
  argumento do `send`. O código continua o mesmo enquanto o envio é a repetição do anterior que falhou: mesmo texto e mesma bandeja de anexos.
  Ele é trocado quando o envio dá certo, quando o texto muda e quando os anexos mudam (o `attachments-changed` já existe). O "Enviar" do
  diálogo de confirmação (`submit(true)`) usa o mesmo código, porque nada saiu ainda. O código fica na memória: recarregar a página o perde
  (aceito).
- **Servidor (`ComposesMessages::send`):** novo parâmetro opcional `?string $sendKey` (até 64 caracteres; nulo = sem proteção, como hoje,
  para aba velha). Logo antes de chamar `SendComposedMessage` (depois da validação, da pergunta de resposta concorrente, da recusa e do
  assumir), `Cache::add("send-key:{userId}:{sendKey}", true, 10 min)`:
  - `add` falhou → é repetição: nada sai; limpa `draft` e anexos (apaga os temporários), cancela a citação, mostra
    "Essa mensagem já tinha saído." no aviso que o Inbox já tem (`notice`) e pede `transcript-refresh`.
  - `SendComposedMessage` devolveu `error` (nada saiu) → `Cache::forget` do código, para o reenvio valer.
  - O `add` atômico também segura dois envios simultâneos com o mesmo código.
- **Testes:** PHP para envio repetido com o mesmo código (uma mensagem só, campo limpo, aviso), código diferente (duas mensagens), sem código
  (comportamento de hoje) e erro do envio liberando o código; node para a regra de quando o código se mantém ou troca.

## Para o construtor

- Onde guardar a regra pura do código (função em `draft-store.js` ou arquivo próprio) e o nome do campo no `composerMode`.
- Cache: o store padrão (Redis em staging e production). Em teste, simular expiração com `Cache::forget`, nunca `travel()`.
