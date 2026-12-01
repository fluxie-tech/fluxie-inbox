# Ticket que não fecha sozinho (design curto)

Aprovado pelo dono em 01/12/2026, na conversa do portão 1.

## Por quê

Numa cobrança o cliente costuma ignorar a mensagem. O dono quer que o ticket continue aberto e à vista na fila até alguém da
equipe encerrar, sem o encerramento automático por inatividade do cliente (aviso, despedida e encerramento) agir nele.

## Metas, não metas e anti-metas

- Meta: quem opera marca um ticket aberto para não fechar sozinho e tem certeza, olhando a fila ou a conversa, de que ele não
  vai fechar.
- Meta: discreto, quase sem texto.
- Não meta: adiar até uma data ("snooze"); etiqueta que bloqueia (pode vir depois, por cima disto); mudar SLA ou não lidas.
- Anti-meta: o operador ligar a chave e o ticket fechar mesmo assim (inclui o aviso de inatividade saindo para o cliente).
- Anti-meta: ícone ou cor com cara de alerta.

## Approaches

- **A, escolhida: chave no próprio ticket.** Explícita, junto da ação de cobrar, sem configuração prévia.
- B: etiqueta que bloqueia, escolhida em Configuração → Encerramento. Reaproveita etiquetas e a Automação, mas o sentido fica
  escondido na configuração, renomear/apagar a etiqueta muda o comportamento e etiqueta de contato bloquearia tickets futuros.
- C: adiar até uma data (Intercom, Freshdesk). Não atende "manter em tela até eu decidir".

## O que foi decidido

- **Onde liga:** item "Não fecha sozinho" no menu ⋯ do cabeçalho da conversa, com ✓ quando ligado; clicar de novo desliga.
- **Como aparece:** só um cadeado pequeno (ícone `lock-closed` do Flux), cor do texto secundário, sem texto visível: ao lado da
  hora no card da fila (Confortável e Compacto) e ao lado do status no cabeçalho. `title`/rótulo acessível "Não fecha sozinho".
- **Efeito:** a rotina `app:close-inactive-tickets` ignora o ticket: sem aviso, sem despedida, sem encerramento.
- **Até quando:** até o ticket ser encerrado à mão. Resposta do cliente não desliga.
- **Quem pode:** quem pode Encerrar esse ticket (mesma permissão do botão Encerrar).
- **Encerramento automático desligado na Configuração:** o item some do menu (o cadeado de um ticket já marcado continua).
- **Registro:** evento do ticket ao ligar e ao desligar (com quem fez), na trilha da Auditoria como os outros eventos.

## Decisões do controlador (para o dono conferir)

- A "linha discreta na conversa" da conversa do portão 1 virou evento do ticket na trilha da Auditoria: a linha do tempo da
  conversa hoje só tem mensagens e notas, e pôr eventos nela é trabalho maior.
- Ticket reaberto ou novo ticket do mesmo contato começa sem a marca (ela é do atendimento, não do cliente).
- **Compacto, avatar:** hoje encolhe para 28 px com o selo do canal deslocado e o card alinhado ao topo; o dono achou
  desproporcional. Decisão do dono (01/12): a foto fica centralizada na altura do card da fila (meio da linha do ticket, não
  presa no topo), e os selos (canal, SLA) mantêm a proporção do Confortável. Vale nos cards da fila e de Encerrados. Medidas
  finais na conferência visual, com antes/depois mostrado ao dono.

## Restrições

- Coluna nova em `tickets` com default (a trava de migração e o upgrade smoke rodam no CI); nada de NOT NULL sem default.
- O filtro vale nos dois lugares da rotina: o pré-filtro SQL (`AutoCloseCandidates`) e a decisão com a linha travada
  (`AutoCloseClock`/`AutoCloseDecision`), para não haver corrida entre ligar a chave e a rodada do minuto.
- Alvo ≥ 24 px, nada abaixo de 12 px, Alpine em build CSP; `DESIGN.md` junto se mudar o que ele descreve.

## Fica para o builder

Nome da coluna e dos eventos, a ação (`Actions/Inbox`) e a autorização na policy, onde o ícone entra no Blade, os testes.
