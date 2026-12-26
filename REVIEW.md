# Instruções de revisão

Responda em português.

## O que é Important aqui
Reserve Important para o que quebra comportamento, vaza dado de outro setor/usuário, pula autorização (Policy, `readableBy`, `can:`) ou perde mensagem do WhatsApp.

## Testes
A meta é ter menos testes e menos frágeis. Aponte como achado:
- Teste que confere marcação: `assertSeeHtml`/regex com classe CSS, `wire:`, `data-` ou estrutura de HTML. Deve conferir estado, banco ou evento.
- Mais de um teste para o mesmo comportamento: junte num teste com cenários (`with()`/dataset).
- Teste de detalhe interno (quantas vezes renderiza, nome de método privado) ou de estilo (`app.css`, tokens).
- Teste novo que só existe para subir a cobertura, sem regra de negócio por trás.

Nenhuma área é intocável: o que decide é a prova. Um teste pode sair quando outro falha com a mesma quebra, ou quando nenhuma quebra que ele pega muda regra, dado, permissão ou mensagem. Quem tira o teste diz qual é o outro e qual quebra usou; sem essa prova, ele fica.

## Não aponte
- O que o CI já cobra: Pint, PHPStan, phpmd, phpat.
- `composer.lock`, `package-lock.json` e arquivos gerados em `public/build`.

## Limite de nits
No máximo cinco Nits por revisão.
