# Etapa 4: desempenho e acessibilidade (09/12/2026)

Branch `review/etapa-4`. Medido com o app rodando localmente (`artisan serve` + Reverb, sessão e cache no Redis, `APP_DEBUG=false`, CSP em enforce, build do Vite), em dois bancos:

- **seeder**: `AmbienteDeTesteSeeder` (379 tickets, 1,2 mil mensagens);
- **carga**: seeder + gerador SQL (20.379 tickets, 498 mil mensagens, 30 mil contatos, 61 mil eventos de ticket, 251 tickets abertos).

O `artisan serve` no Windows atende uma requisição por vez: os tempos absolutos (TTFB, LCP) servem só para comparar, não como número de produção.

## 1. Congelamento ao trocar de conversa (corrigido nesta branch)

Relato do dono: na production, trocar de conversa congela 5–10 s várias vezes.

- **Causa reproduzida.** O "digitando…"/"gravando…" do compositor (`typing`/`recording` da Inbox) chamava o WAHA dentro da requisição, com timeout de 15 s. O Livewire enfileira as ações do componente: o clique em outra conversa só sai depois que a chamada volta. Com um WAHA falso de 8 s, o `select` ficou **15,6 s** parado no navegador e ainda foi junto com o `typing(false)`, que chamava o WAHA de novo.
- **Correção.** O aviso ao WAHA roda depois da resposta (`defer`; no PHP-FPM da imagem, o `fastcgi_finish_request` libera o navegador antes), com timeout de 3 s. Testes: o aviso só sai depois da resposta, e com timeout de 3 s (mutação conferida).
- **Depois da revisão independente:** a marca "atendente ativo" é gravada na requisição. Um número de sequência por ticket garante que só o aviso mais novo vá ao WAHA. Um disjuntor pausa os avisos do canal por 30 s quando o WAHA não responde em 3 s. Reagir, editar e apagar passaram a ter timeout de 5 s.
- **Descartado:** `#[Async]`. A resposta atrasada do `typing(false)` trazia o snapshot antigo, e o componente voltava ao ticket anterior enquanto a tela mostrava o novo (risco de enviar no ticket errado).
- **Também sem digitar (relato do dono).** O pool do PHP-FPM da imagem base tem 20 workers (`PHP_FPM_PM_MAX_CHILDREN` padrão do serversideup; o compose não muda). Antes da correção, cada aviso de presença prendia um worker por até 30 s (`online` + presença) com o WAHA lento. Com alguns atendentes digitando, o pool enche e **todas** as requisições esperam. Com a correção, o worker fica preso até ~6 s depois da resposta. A conferir na production: latência real do `/presence` do WAHA, avisos "Presença (…) falhou" no log, e a aba Network durante um congelamento.
- **Local:** troca de conversa isolada leva 0,4–0,5 s (0,7–0,9 s com CPU 4×), com 20 mil tickets.

## 2. Servidor

Consultas por página (GET, admin):

| | seeder | carga |
|---|---|---|
| Consultas por página | 18–37 | iguais (sem N+1 por volume) |
| SQL somado por página | ≤ 4 ms | ≤ 70 ms |

Com o volume da carga, nenhuma consulta de tela passou de 70 ms. As mais caras:

| Onde | Tempo (carga) | Por quê |
|---|---|---|
| Histórico com busca (`q`) | 66 ms | EXISTS correlacionado em messages dentro de OR (não usa o trigram) |
| Etiquetas (Configurações) | 46 ms | `withCount` em ticket_tag/contact_tag sem índice por tag_id |
| Retenção | 35 ms | agregação em messages inteira a cada render |
| Inbox com ticket encerrado de 4 mil mensagens | 41 ms (76 consultas) | `max(id)` de messages por ticket sem índice (ticket_id, id); as 76 consultas contra 26 do ticket aberto não foram investigadas |
| Contatos (lista e busca) | 16–19 ms | `order by lower(name)` sem índice; `ilike` sem trigram, com count + página |
| Relatórios (heatmap) | 15 ms | junção messages × tickets por `sent_at` |

Achados de custo fixo:

- **`Setting::get` sem cache:** 10 a 19 SELECTs iguais por página, em toda página (e no envio e na ingestão, pela leitura).
- Contagem de SLA estourado roda 2× por página (faixa e menu).
- Abrir um ticket: 48 consultas, com o ticket lido 8 vezes; 5 a 7 `/broadcasting/auth` por troca (canal privado + presença do ticket).
- Tempo real: um `ticket.updated` gera 1 POST por aba aberta (o Livewire junta os componentes), com 16 consultas.

Limites da carga: textos vêm de ~30 frases (favorece a busca do Histórico); não há eventos `message_in/out` por mensagem, então a Auditoria (paginação sobre ticket_events por data, sem índice por `created_at`) **não foi testada** no volume real. A revisão estática (por leitura) aponta também: `tickets.contact_id` sem índice total, contagem de não lidas da Fila lendo todas as mensagens do ticket, Fila e Equipe sem limite, Backups listando o bucket a cada render, poll de 5 s de Canais chamando o WAHA.

## 3. Navegador

- **HTML da Inbox:** 1,5 MB (78 KB com gzip), 251 cards da Fila, 7.414 elementos no DOM. 296 KB são comentários de marcação do Livewire e 380 KB são atributos `class`.
- **Carga da Inbox com CPU 4×:** LCP 1,9 s, sendo 1,4 s de atraso de renderização. Reflow forçado de 274 ms no `setStickyPositionStyles` do Flux. CLS 0,045 na carga e 0,11 ao trocar de conversa (barra de ações do cabeçalho).
- **Troca de conversa com CPU 4×:** uma tarefa longa de 230–300 ms por troca.
- CSS de 356 KB (49 KB com gzip).
- Compressão e cache dos assets ficam no nginx da imagem base; não foram vistos localmente.

## 4. Acessibilidade

- **Lighthouse:** 100 em todas as 22 telas (desktop, tema escuro), em 5 telas no tema claro e em 8 no celular, inclusive com a conversa aberta. Única falha, em toda página: o botão "Buscar" da barra lateral tem nome acessível diferente do texto visível ("Buscar Ctrl K").
- **Teclado (Inbox, 1280 px):**
  - não há link "pular para o conteúdo";
  - da barra lateral até a conversa são ~250 paradas de Tab, uma por card da Fila;
  - o foco inicial fica no compositor.
- **Por leitura de código, não visto no navegador:**

| Item | Critério |
|---|---|
| Editor de fluxo (Rete) não operável por teclado: ligar, mover e selecionar blocos | 2.1.1, 2.5.7 |
| Sheet de detalhes e prévia de foto sem prender o foco | 2.4.3 |
| Mensagem nova e item novo da Fila sem região viva | 4.1.3 |
| View Transitions ignoram `prefers-reduced-motion` | |
| Abas Responder/Nota sem setas | |
| Alternância do código de 2FA num `span` sem teclado | 2.1.1 |

- Da auditoria de 14/11, texto de 10–11 px, alvos pequenos e `wire:confirm` nativo já foram resolvidos.

## Pendências para decidir

Ver o resumo levado ao dono; nada além do item 1 foi corrigido.
