# Rodada do impeccable na Fila/Conversa — plano

Branch `feat/impeccable-inbox`. Pedido do dono (01/12/2026): seed maior para a conferência, correção do erro de console do menu ⋯
e a rodada `/impeccable critique` → `/impeccable polish` na Fila/Conversa. As tarefas do polish entram neste plano depois da crítica
(o snapshot da crítica é o backlog; o dono aprova o que entra).

## Tarefa 1: cenário `FilaCheia` no seed de teste

Dia cheio na Fila para conferir rolagem e densidade: 40 conversas abertas, determinísticas (semente fixa).

- Criar `database/seeders/Cenarios/FilaCheia.php` e chamá-lo no fim do `AmbienteDeTesteSeeder` (depois de `RelatoriosDoMes`).
- 26 aguardando, 12 em atendimento (6 do admin, 6 do `Atendente Teste`), 2 pendentes; setores repartidos entre os ativos (os do
  atendente só entre os 2 dele); espera crescente (2 a ~60 min) com `sla_warn_at` = espera + 35 min e `sla_due_at` = espera + 45 min
  (poucos estourados, alguns perto); uma etiqueta da conversa em ~1/4 dos tickets; 1 a 3 mensagens do cliente com texto de
  distribuidora (orçamento, entrega, boleto, troca); nas em atendimento, uma resposta da equipe e às vezes nova mensagem do cliente
  depois dela; 2 em atendimento com `auto_close_paused_at` (marca "Não fecha sozinho").
- Constantes públicas `AGUARDANDO`, `EM_ATENDIMENTO`, `PENDENTE` para o teste.

RED: em `tests/Feature/Seeders/AmbienteDeTesteSeederTest.php`, `test_fila_cheia_tem_quarenta_conversas_abertas_com_dois_atendentes`:
roda só `FilaCheia` (com `UsuariosDeTeste` antes, via `$this->seed([...])`) e confere as contagens por status, que as em atendimento
ficam com dois usuários distintos, que existe ticket com `sla_due_at` no passado e com `sla_warn_at` no passado e `sla_due_at` no
futuro, que existe ticket com etiqueta de conversa, e que 2 têm `auto_close_paused_at`. Incluir `FilaCheia` no
`test_cada_cenario_recusa_rodar_em_producao` se ele listar os cenários um a um.

## Tarefa 2: erro `InvalidStateError: showPopover` ao fechar o menu ⋯ com Esc

Causa (systematic-debugging, reproduzida no Chrome): o gatilho do `flux:dropdown` do cabeçalho
(`resources/views/livewire/inbox/inbox.blade.php:292`) tem `tooltip="Mais ações"`. No Esc o Flux fecha o menu e devolve o foco ao
gatilho; o foco abre o tooltip (`showPopover`) durante o fechamento do menu e o navegador recusa. O ⋯ do canal (sem tooltip) não
erra; removendo o popover do tooltip, o erro some.

Correção: trocar `tooltip="Mais ações"` por `title="Mais ações"` (mesmo padrão do anexo e das respostas rápidas).

RED: teste de componente que renderiza o cabeçalho com o menu ⋯ e afirma que o gatilho do `header-more-menu` não fica dentro de
`ui-tooltip` (o HTML do `flux:button` com `tooltip` gera `<ui-tooltip>` em volta do botão) e que tem `title="Mais ações"`. Procurar
teste existente do cabeçalho (`header-more-menu`) e acrescentar ali.

## Tarefas 3+: polish da Fila/Conversa

Entram depois da crítica, a partir do snapshot (`impeccable critique-storage latest`), com aprovação do dono.
