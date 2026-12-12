# 05 · Inventário: 03-telas.md × código (10/12/2026)

Feito por agentes só leitura (Sonnet + CodeGraph). Os testes que "provavelmente quebram" vêm da leitura do código; ninguém rodou a suíte. As decisões do dono ficam no fim de cada parte e são tomadas por fase, quando a fase começar.

---

# Parte A: Shell, Inbox, Acesso, Minha conta, Instalação e Erros

# Inventário A: 03-telas.md × código (somente leitura)

Legenda: EXISTE / PARCIAL / NÃO EXISTE / MUDA COMPORTAMENTO. Testes citados vêm de leitura de código, não foram rodados.


<!-- parte b -->
# Parte B: Shell, head, marca, estados globais, Erros

Base: `03-telas.md` (cinco estados, Shell/head/marca, Erros) e `02-componentes.md` (menu lateral, barra inferior, faixa, skeleton, estado vazio, folha, toast). Caminhos relativos a `C:\Projetos\chatbot`. Verificado por leitura de código; linhas aproximadas onde indicado com "~".

## 1. Cinco estados globais (topo de 03-telas.md)

| Item | Situação | Onde | Observação |
|---|---|---|---|
| Vazio (componente + frase + ação só se houver) | PARCIAL | `resources/views/components/empty-state.blade.php` (usado em 13 telas, ex. `livewire/inbox/queue.blade.php:74,76,110,112`) | Existe com título, descrição opcional e slot de ação. Falta a ilustração de balões em `accent-soft`: hoje é ícone Heroicon num círculo `muted` (`empty-state.blade.php:7`) ou ícone solto no `compact`. Texto da Fila vazia hoje: "Nenhum ticket por aqui." (spec: "Ninguém esperando") e "Nada encontrado para «…»" (spec: "Nada por aqui" + "Limpar filtro"). |
| Carregando: skeleton no formato do conteúdo, sem spinner de página inteira | PARCIAL | `components/skeleton-rows.blade.php`; usado só em `livewire/contacts/index.blade.php:34` e `livewire/history/index.blade.php:71` | Só um formato (avatar + 2 barras) e só em Contatos e Histórico. Fila do Inbox, conversa (bolhas alternadas), Equipe, Relatórios, Auditoria etc. não têm skeleton. Brilho: `animate="pulse"` do Flux, não "1,4 s" próprio. Reduced-motion: há regra global em `resources/css/app.css:130` (não conferi se cobre o skeleton). |
| Erro: estado vazio com ícone `danger-soft`, "Não deu para carregar…", "Nada se perdeu.", botão "Tentar de novo" | NÃO EXISTE | grep em app/, resources/ e lang/ por "Não deu para carregar", "Nada se perdeu", "Tentar de novo" não acha nada | Não há estado de erro de carregamento por tela. Falha de rede em requisição Livewire só tem o tratamento padrão (e o alerta "Sem conexão com o servidor", ver abaixo). Há "Reenviar" por mensagem (`timeline.blade.php:125`), que é outra coisa. |
| WhatsApp desconectado: faixa `danger` no topo da área de conteúdo, igual em todas as telas; admin vê "Ver canais" | PARCIAL | `livewire/alerts/banner.blade.php:11-24`; `app/Livewire/Alerts/Banner.php` (`canSeeChannels` = `isAdmin()`); layouts `layouts/app.blade.php:3` e `layouts/inbox.blade.php:3` | Existe em todas as telas logadas (os dois layouts incluem o Banner) e "Ver canais" só para admin. Mas o desenho é outro: linha fina de 12 px (`text-xs`, `px-5 py-1`), só um ponto vermelho `bg-danger` sem fundo `danger`, e "Ver canais" fica dentro de um menu "..." (`banner.blade.php:13-23`), não é botão `xs`. Texto atual: "WhatsApp desconectado: {canais}". |
| Tempo real reconectando: faixa `warn` com spinner, "Reconectando ao servidor… Pode continuar escrevendo." | PARCIAL | `banner.blade.php:32-37` (`#alerts-reconnecting`), lógica em `resources/js/alerts.js:163-180` | Existe com "Reconectando ao servidor…" e ponto âmbar (`bg-warn`), sem spinner e sem "Pode continuar escrevendo.". Existe um terceiro estado que o spec não prevê: vermelho "Sem conexão com o servidor" (`banner.blade.php:26-29`), que entra depois de 30 s de queda (`alerts.js:170`). |

## 2. Shell, <head> e marca

| Item | Situação | Onde | Observação |
|---|---|---|---|
| Menu lateral desktop de 240 px | PARCIAL | `resources/views/layouts/app/sidebar.blade.php:10` (`flux:sidebar sticky collapsible`) | Largura é o padrão do Flux (`w-64` = 256 px, ver `vendor/livewire/flux/stubs/.../sidebar/index.blade.php:17`), não 240. Só visual. |
| Topo do menu: empresa com logo/monograma, nome e "Pessoa · Papel" | PARCIAL | `sidebar.blade.php:15` + `components/app-logo.blade.php` | Logo ou monograma (inicial, `accent`) e nome da empresa existem. "Pessoa · Papel" não existe no topo: nome e e-mail ficam no menu do usuário embaixo (`components/desktop-user-menu.blade.php`), papel não aparece. |
| Busca "Buscar" com `Ctrl K` logo abaixo do topo | EXISTE (só visual) | `sidebar.blade.php:27-30`, `resources/js/command-palette.js` | Já abre o diálogo Ctrl+K. |
| Grupos "Atendimento" (Fila, Contatos, Histórico) e "Acompanhamento" (Equipe, Relatórios, Automação, Auditoria) | PARCIAL | `app/Support/Navigation.php:27-36`, `sidebar.blade.php:32-43` | Itens e ordem batem, mas a barra é plana: não há cabeçalhos de grupo (o comentário em `Navigation.php:33-34` diz que a seção só separa Configuração). Teste `tests/Feature/Layout/SidebarTest.php` afirma `assertStringNotContainsString('Acompanhamento', ...)` (linha ~108): quebra se o rótulo de grupo for renderizado para admin. |
| Configuração embaixo | PARCIAL | `sidebar.blade.php:45-49` (`mt-3`, logo após a lista) | Fica logo depois dos itens, não colado ao rodapé; o menu do usuário é que está embaixo (`:55`). Só visual. |
| Item ativo (`surface` + borda + `shadow-1` + ícone accent) | EXISTE (só visual) | `:current` nos itens do sidebar; `livewire/navigation/queue-item.blade.php:16` | Hoje usa o estilo `data-current` do Flux. |
| Selos da Fila no menu (aguardando e SLA estourado) | EXISTE | `livewire/navigation/queue-item.blade.php:16-31`, `app/Livewire/Navigation/QueueItem.php` | Ao vivo. Recolhido vira ponto sobre o ícone (:20-24). |
| Sino de alertas no menu | EXISTE | `sidebar.blade.php:17` (`<livewire:alerts.bell />` no cabeçalho do menu), `livewire/alerts/bell.blade.php` | Spec põe o sino na barra superior do celular (ver Celular). |
| Trilho de 64 px (só ícones, tooltip) | PARCIAL | `sidebar.blade.php:16` (`flux:sidebar.collapse`), classes `in-data-flux-sidebar-collapsed-desktop:*` | Recolher existe (Flux, `data-flux-sidebar-collapsed-desktop:w-14` = 56 px, não 64). Tooltip no botão de colapso existe; tooltip por item não conferi. |
| No Inbox o menu vira trilho por padrão | MUDA COMPORTAMENTO | `layouts/inbox.blade.php` usa o mesmo `app.sidebar`; nenhum JS recolhe o menu (grep "sidebar" em `resources/js` só acha `system-update.js:117`) | Hoje o menu abre expandido no Inbox até a pessoa recolher. Testes que provavelmente quebram: `tests/Feature/Layout/SidebarTest.php` (`test_sidebar_e_recolhivel_no_desktop_para_todos_os_papeis` ~135, `test_botao_buscar_tem_nome_e_a_dica_do_atalho_some_com_a_barra_reduzida` ~56 e `test_ponto_da_fila_fechada_*` ~150, se o estado inicial mudar no HTML) e `tests/Feature/Navigation/QueueItemTest.php`. |
| Escolha de expandir/recolher lembrada por pessoa | NÃO EXISTE | Flux guarda só `flux.appearance` no localStorage (confirmado em `vendor/livewire/flux/dist/flux.min.js`); nada em `resources/js` | O estado do menu não é persistido nem no navegador. "Por pessoa" é ambíguo: hoje as preferências por pessoa são colunas em `users` (`queue_density`, `queue_sort`, `app/Models/User.php:36,52`) e o painel de detalhes é por navegador (`resources/js/ticket-details.js:9,51`, localStorage). |
| Celular: barra superior de 56 px | PARCIAL | `sidebar.blade.php:59-61` (`flux:header lg:hidden` só com o botão de gaveta); `layouts/inbox.blade.php:2` já desconta 3.5rem (=56 px) | Altura de 56 px bate, mas o conteúdo é só o botão da gaveta. Monograma, título, busca e sino não estão na barra: moram na gaveta (sidebar mobile). |
| Celular: barra inferior de 68 px (Fila com selo de atrasados, Contatos, Histórico, Mais) | NÃO EXISTE | nenhuma `bottom-nav` nas views (grep) | Hoje a navegação mobile é a gaveta do Flux (`flux:sidebar.toggle`). A barra some "dentro da conversa e nas folhas": exigiria nova regra. Nova função de navegação: decisão do dono. |
| "Mais": Equipe, Relatórios, Automação, Auditoria, Configuração, Minha conta | NÃO EXISTE | itens existem no menu (`Navigation.php`, `accountGroups()` :110) | Destinos existem, o agrupamento "Mais" não. |
| Folha (celular): topo arredondado, alça, 88 % da altura, véu, arrasto para fechar | NÃO EXISTE | só `flux:modal` flyout em `livewire/contacts/contact-card-full.blade.php`; Nova conversa em `flux:modal` central (`livewire/inbox/new-conversation.blade.php:6`); Transferir e Encerrar são painéis inline (`inbox.blade.php:~32-37`, `partials/transfer.blade.php`, `partials/close.blade.php`) | Não há componente de folha nem arrasto. Transferir/Encerrar não são modais hoje (o spec fala em modal de 480/440 px no desktop, é tela do Inbox, fora da minha parte). |
| Marca do cliente no topo do menu | EXISTE (só visual) | `components/app-logo.blade.php`, `app/Settings/CompanySettings.php:15-46` (`name()`, `logoUrl()`), rota `marca/logo` (`routes/web.php:56`), monograma em `components/avatar.blade.php:22,31` | Logo ou monograma (inicial, `bg-accent text-accent-foreground`) já existe. Raio `radius-md` não conferi. |
| Marca na tela de login | EXISTE (só visual) | `layouts/auth/simple.blade.php:8-10` (via `layouts/auth.blade.php`) | Layouts `card` e `split` também têm a marca (`card.blade.php:10`, `split.blade.php:11,29`); só o `simple` é usado pelo `layouts::auth`. Spec pede 48 px centralizado; hoje é `size="sm"` alinhado à esquerda no desktop. |
| Marca na instalação | EXISTE (só visual) | `layouts/setup.blade.php:10-11`; `app/Livewire/Setup/Install.php:21` usa `layouts::auth` | Duas telas diferentes (setup logado e instalação). |
| Marca nos e-mails | NÃO EXISTE | nenhuma Mailable/MailMessage em `app/` e `resources/views/vendor` só tem `livewire/` | O app não define e-mail próprio. Redefinir senha e verificar e-mail saem pelos modelos padrão do Laravel/Fortify; personalizar é função nova. Decisão do dono. |
| Nome da empresa ao lado e no título da aba | PARCIAL | nome ao lado: `app-logo.blade.php`; título: `resources/views/partials/head.blade.php:4-6` | Hoje: `{Tela} - {Empresa}` (traço, sem contador). Spec: `({n}) {Tela} · {Empresa}`. Nome do título da tela do Inbox é "Atendimento" (`app/Livewire/Inbox/Inbox.php:29`), spec chama de "Fila". |
| Título com contador de não lidas (some em zero) | NÃO EXISTE | nenhum `document.title` em `resources/js`; sem contagem global de não lidas | "Não lidas" existe só por card (`TicketQueue.php:16-22`, `components/unread-badge.blade.php`) e como alertas no sino (`Bell.php:187`). Não há total para o título, nem JS que o atualize ao vivo ao navegar (`wire:navigate`). Decisão: o que conta (mensagens não lidas, tickets com não lidas, aguardando?). Testes: não há teste do `<title>`; `tests/Feature/Layout/*` não afirmam o formato. |
| `<link rel="icon" href="/favicon.ico" sizes="48x48">` | PARCIAL | `partials/head.blade.php:11` (`sizes="any"`), `public/favicon.ico` | Só o atributo `sizes` difere. A página de erro usa o mesmo (`errors/layout.blade.php:9`). |
| `<link rel="icon" href="/favicon.svg" type="image/svg+xml">` | EXISTE | `head.blade.php:12`, `public/favicon.svg` | Conteúdo do SVG é o que mudaria. |
| `<link rel="apple-touch-icon" href="/apple-touch-icon.png">` | EXISTE | `head.blade.php:13`, `public/apple-touch-icon.png` | Idem. |
| `<link rel="manifest" href="/site.webmanifest">` | NÃO EXISTE | nenhum `site.webmanifest` em `public/` nem rota (grep "manifest" só acha o manifest de build do Vite, `AssetVersion.php`) | Nova função (instalação/PWA). Decisão do dono. |
| Manifest por rota com `name` = nome da empresa | NÃO EXISTE | sem manifest | Depende do item acima. O spec marca como "se der". |
| `<meta name="theme-color">` claro e escuro | NÃO EXISTE | ausente em `head.blade.php` e em `errors/layout.blade.php` | Só muda cores de barra do navegador; precisa decidir se vem fixo (#1763D1/#0D131D) ou do tema. |

## 3. Faixa de aviso, skeleton, estado vazio, toast (02-componentes.md)

| Item | Situação | Onde | Observação |
|---|---|---|---|
| Faixa (callout) larga no topo, ícone 20, texto 14, ação `xs` secundária à direita | PARCIAL | `livewire/alerts/banner.blade.php`; `Banner.php` | Hoje é linha compacta de 12 px (comentário "spec 4a" e `tests/Feature/Alertas/AlertBannersCompactTest.php`: `test_avisos_dividem_uma_linha_compacta_em_12_px`, `test_botoes_da_linha_tem_alvo_de_24_px` quebram se virar callout de 14 px). Ícone é um ponto de 8 px; ação é menu "...". |
| Variante `danger` (WhatsApp desconectado) | EXISTE | `banner.blade.php:11-24` | Ver seção 1. |
| Variante `warn` com spinner (reconectando) | PARCIAL | `banner.blade.php:32-37` | Sem spinner. |
| Variante `bot` (Automação atendendo: "Se você responder, assume a conversa.") | PARCIAL | `livewire/inbox/inbox.blade.php:40-42` | Existe aviso de triagem (status PENDENTE): "Em triagem automática: a Automação ainda conduz esta conversa. Você pode ler e transferir.". Texto e regra do spec diferem: "se você responder, assume" não é o que a tela diz hoje. Confirmar se responder em PENDENTE já assume (regra do Inbox, fora desta parte). |
| Variante `ok` (Encerrado · motivo, "Se o cliente escrever de novo, abre um ticket novo.") | NÃO EXISTE | grep por esses textos não acha | Não achei faixa de ticket encerrado na conversa. Frase também aparece só no spec. Possível função nova ou texto novo: decisão do dono. |
| Variante `info` (`accent-soft`) | NÃO EXISTE | nenhuma | Sem uso identificado hoje. |
| Avisos que existem e o spec não lista | MUDA COMPORTAMENTO | `banner.blade.php`: "SLA estourado: N · Abrir" (:39-45), "WhatsApp voltou: X" (:47-52), "Silenciar som 15 min / 1 h" (:15-18), "Dispensar avisos", "Sem conexão com o servidor" vermelho | O spec descreve só danger e warn. Se o redesenho remove SLA estourado ou "voltou", muda regra. Testes: `tests/Feature/Alertas/BannerTest.php` (muitos: `assertSee('SLA estourado: 1')` ~105, `assertSee('Ver canais')` ~349), `DismissibleBannersTest.php`, `ChannelDownGraceTest.php`. Pergunta ao dono: manter esses quatro avisos? |
| Skeleton (Flux skeleton; fila: avatar + 2 barras; conversa: bolhas alternadas) | PARCIAL | `components/skeleton-rows.blade.php` (Fila-like), `tests/Feature/Components/SkeletonRowsTest.php` | Só formato de lista. Sem versão bolhas. Aplicado em 2 telas. |
| Estado vazio (ilustração SVG inline `accent-soft`/`line-strong`, título 16/600, frase 14) | PARCIAL | `components/empty-state.blade.php` | Hoje: ícone, título `text-sm font-semibold` (14 px, não 16), descrição `text-xs` (12 px, não 14). Testes: `tests/Feature/Components/EmptyStateTest.php` (`test_icone_fica_num_circulo_fora_do_compacto` e `test_circulo_do_icone_usa_o_fundo_muted_visivel_no_tema_claro` quebram se trocar por ilustração) e `EmptyStateScreensTest.php`. |
| Toast (Flux toast; embaixo no centro, 360 px, 6 s, `role="status"/"alert"`, ação "Desfazer") | EXISTE (só visual) | `sidebar.blade.php:71-75` (`@persist('toast') flux:toast.group`); usos `Flux::toast` em `app/Livewire/Inbox/Inbox.php:263`, `TicketTags.php:88,105`, `TranscriptPage.php:88`, `ContactCard.php:121,183` | Duração: 6000 ms em etiquetas, 8000 ms em "Nota apagada." (`TranscriptPage.php:88`). Ação com "Desfazer" já existe (nota apagada). Posição/cores são padrão do Flux. Toast "Transferido para Setor · Pessoa" não achei: transferir hoje não dispara toast (a conferir na parte do Inbox). |
| Folha (celular) | NÃO EXISTE | ver seção 2 | Duplicado de propósito. |

## 4. Erros (403, 404, 419, 500, 503)

| Item | Situação | Onde | Observação |
|---|---|---|---|
| Layout do Acesso com a marca do cliente e ilustração de balões "quebrado" | MUDA COMPORTAMENTO | `resources/views/errors/layout.blade.php:2,17` | O layout de erro é propositalmente isolado: sem `partials.head`, `CompanySettings`, `@auth` ou banco (comentário na linha 2) para o 500 renderizar com o banco fora. Mostra `config('app.name')`. Marca do cliente (logo/nome vindos de `settings`) exige banco. Teste: `tests/Feature/ErrorPagesTest.php::test_500_renderiza_sem_banco` quebra se o layout passar a consultar `CompanySettings`. Pergunta: aceitar fallback (tentar a marca e cair em `app.name` se o banco falhar)? Ilustração: não existe, só SVG novo. |
| 403: "Você não tem acesso a esta tela" / "Peça a quem administra o sistema." / "Voltar para a Fila" | MUDA COMPORTAMENTO | `resources/views/errors/403.blade.php` | Hoje: "Acesso negado" / "Seu usuário não tem permissão para esta página." / botão "Voltar ao início" (`route('home')`, `layout.blade.php:27`; `/` redireciona para `/inbox`, `SidebarTest::test_a_raiz_leva_ao_atendimento`). Textos mudam: `tests/Feature/ErrorPagesTest.php::test_403` (`assertSee('Acesso negado')`). Destino "Fila" = `route('inbox')`: só trocar rótulo e rota. |
| 404: "Não encontramos esta página" / "O endereço pode ter mudado." / "Voltar para a Fila" | MUDA COMPORTAMENTO | `errors/404.blade.php` | Hoje: "Página não encontrada" / "O endereço pode ter mudado ou não existe." / "Voltar ao início". Quebra `ErrorPagesTest::test_404_em_portugues_com_volta_ao_inicio` (3 asserts: título, `href="route('home')"`, "Voltar ao início"). |
| 419: "Sua sessão expirou" / "Por segurança, entre de novo. O que você escrevia foi guardado neste navegador." / "Entrar de novo" | MUDA COMPORTAMENTO | `errors/419.blade.php` | Hoje: "Sessão expirada" / "A página ficou aberta por muito tempo. Volte e tente de novo." / "Voltar ao início". Quebra `ErrorPagesTest::test_419`. A frase "foi guardado" é verdadeira para o compositor: rascunho é gravado em localStorage a cada digitação, chave `rascunho:{userId}:{ticketId}:{modo}` (`resources/js/composer-mode.js:195-206`, `resources/js/draft-store.js:1,22`), e sobrevive ao reload (`asset-version.js:3`). Mas só cobre o compositor do Inbox, não formulários de Configuração/Contato; e a página de erro não verifica nada, só afirma. Nota: erro 419 de requisição Livewire não passa por essa view (o Livewire trata sozinho; não há `interceptRequest` para 419 em `resources/js`). Pergunta: texto vale como está (só compositor) ou limitar a frase? "Entrar de novo" vai para `login` em vez de `home`. |
| 500: "Algo deu errado do nosso lado" / "Nada se perdeu. Tente de novo em instantes." / "Tentar de novo" | MUDA COMPORTAMENTO | `errors/500.blade.php` | Hoje: "Algo deu errado" / "O erro foi registrado. Tente de novo em instantes." / botão "Voltar ao início". "Nada se perdeu." é uma promessa nova que não dá para garantir (um 500 no meio de gravação pode perder dado). `ErrorPagesTest::test_500_renderiza_sem_banco` afirma 'Algo deu errado' (continua passando se mantido como prefixo). "Tentar de novo" = recarregar a URL (`javascript` inline é bloqueado pela CSP, ver comentário em `503.blade.php:3`): precisa de `<a href="{{ url()->current() }}">` ou similar. |
| 503: "Estamos em manutenção" / "Voltamos em alguns minutos. Esta página se atualiza sozinha." / sem ação | MUDA COMPORTAMENTO | `errors/503.blade.php:4-14` | Auto-atualiza: EXISTE (`<meta http-equiv="refresh" content="10">`, :5) e sem botão (`sem_botao`, :7). Mas hoje há dois textos conforme `RestoreProgress::isRunning()`: "Restauração do banco em andamento" / "O sistema volta em instantes..." e "Sistema em manutenção". O spec tem um só e perde a distinção restauração × manutenção. Testes: `ErrorPagesTest::test_503_mantem_as_duas_mensagens` e `tests/Feature/Restore/MaintenanceExceptionTest.php` (503 em /login), `RestoreStatusTest.php`. Pergunta: manter os dois textos? |
| Código pequeno em mono embaixo ("Erro 404") | PARCIAL | `errors/layout.blade.php:21-23` | Código existe, mas em cima do título e só "404" (`text-sm font-medium text-ink-3`), sem "Erro" e sem mono. Só visual. |
| Cartão central 400 px sobre `canvas` | EXISTE (só visual) | `errors/layout.blade.php:19` (`max-w-[400px]`, `bg-canvas`, `border-line`) | Raio é `rounded-xl`, padding `p-7` (28, spec 32). |


<!-- parte c -->
# Parte C: Acesso, Minha conta e Instalação (03-telas.md × código)

Legenda: EXISTE = só visual muda; PARCIAL; NÃO EXISTE = função nova (decisão do dono); MUDA = existe, mas o redesenho altera regra/fluxo.
Achado estrutural: `config/fortify.php:163-173` só liga `twoFactorAuthentication` e `passkeys`. Não há `resetPasswords` nem `emailVerification`, então as rotas `password.request`, `password.email`, `password.update` e `verification.send` não existem (conferido em `php artisan route:list`). As views forgot-password, reset-password e verify-email estão no repositório, mas são código morto, sem rota.

## Acesso

| Item | Situação | Onde | Observação |
|---|---|---|---|
| Layout único: coluna central 400 px sobre canvas, marca no topo | PARCIAL | `resources/views/layouts/auth/simple.blade.php:6-20` (via `layouts/auth.blade.php`) | Coluna `max-w-[400px]`, card `bg-surface` com borda e `p-7` (28 px; o doc pede 32), `rounded-xl`. Marca (avatar `size="sm"` + nome) fica no canto superior esquerdo em desktop, não centrada; o doc pede 48 px. Tem rodapé "Todo acesso é registrado na auditoria" que o doc não cita. No celular o card continua com borda (doc: sem cartão, 16 px de lateral). `layouts/auth/card.blade.php` e `split.blade.php` são de starter-kit e não são usados. |
| Marca do cliente (logo ou monograma) | EXISTE | `simple.blade.php:9` (`CompanySettings::logoUrl()/name()`, `x-avatar single accent`) | Só ajustar o tamanho. |
| Entrar: e-mail, senha, primário "Entrar" | EXISTE | `resources/views/pages/auth/login.blade.php:13-39`; Fortify `login` (`FortifyServiceProvider.php:71`) | Também tem "Manter conectado" (:32-35) e bloco "Sem acesso?" (:42-47), que o doc não cita. |
| Entrar: mostrar/ocultar senha | PARCIAL | login.blade.php:23-29 (campo sem `viewable`) | `viewable` existe em reset-password:32,44, confirm-password:28 e settings/⚡security:197-215, mas não no login. Só visual. |
| Entrar: "Esqueci a senha" | NÃO EXISTE e MUDA | Sem link nem rota (`Features::resetPasswords` desligado) | Decisão deliberada: `tests/Feature/Auth/LoginScreenTest.php:21` (`assertDontSee('Esqueci minha senha')`) e `:37` (`assertDontSee('Esqueci')`) travam a ausência. O acesso é criado pelo administrador (login.blade.php:44). |
| Entrar: divisor "ou" + "Entrar com passkey" | NÃO EXISTE (no login) | Backend existe: rotas `passkey.login-options` e `passkey.login` (Laravel\Passkeys); componente `resources/views/components/passkey-verify.blade.php`; `resources/js/auth-ui.js:98-129` | O `x-passkey-verify` só é usado em confirm-password.blade.php:10; o login não o inclui. O componente já tem ícone `finger-print` e divisor, mas o divisor diz "Ou continue com e-mail", o botão é `variant="outline"` e o rótulo é "Entrar com chave de acesso" (lang/pt_BR.json:117). Incluir no login é montar peça pronta, mas muda a tela de entrada. |
| Entrar: erro de credencial no topo, sem dizer qual campo errou | MUDA COMPORTAMENTO | `FortifyServiceProvider.php:41-60`; `LoginScreenTest.php:58-75` | Hoje o erro `auth.failed` aparece e o campo e-mail recebe `aria-invalid="true"`. `test_login_com_erro_marca_o_campo` exige isso e quebra se o erro sair do campo. |
| Esqueci a senha: e-mail + "Enviar link", confirmação sem revelar se o e-mail existe | NÃO EXISTE e MUDA | View morta `pages/auth/forgot-password.blade.php`; sem rota; `lang/pt_BR/passwords.php:10` ("Não existe nenhum usuário com o e-mail indicado") revelaria o e-mail se ligado | View em inglês com `__()`. `tests/Feature/Auth/PasswordResetTest.php` (4 testes) fica pulado (`skipUnlessFortifyHas`). Ligar a feature quebra os 2 asserts de `LoginScreenTest`. Exige e-mail de saída configurado. |
| Redefinir senha: nova senha, confirmação, requisitos ao vivo | PARCIAL (morta) | `pages/auth/reset-password.blade.php:24-45` (`viewable`, `passwordrules`) | Sem rota. Não há lista de requisitos com check ao vivo em nenhuma tela. Regra: `AppServiceProvider.php:73-79` (produção: mín. 12, maiúscula/minúscula, letras, números e símbolos; fora de produção, sem regra). `passwordrules` é só dica para gerenciador de senhas; os requisitos ao vivo são JS novo. |
| Verificar e-mail: "Enviamos um link para…", "Reenviar" desabilitado 60 s com contador | NÃO EXISTE | `pages/auth/verify-email.blade.php:14-19` (form para `route('verification.send')`, que não existe) | `User` não implementa `MustVerifyEmail` (`app/Models/User.php` sem a interface), então o middleware `verified` sempre passa e a tela é inalcançável. A instalação grava `email_verified_at` (Install.php:87). Sem contador nem ilustração. `EmailVerificationTest.php:21` fica pulado. |
| Confirmar senha: explicação, campo, "Confirmar" | EXISTE | `pages/auth/confirm-password.blade.php:3-34`; rota `password.confirm` | Ligada à Segurança (`routes/settings.php:19`, middleware `password.confirm`). O texto é "Esta é uma área protegida…"; o doc sugere "Para mexer na segurança, confirme sua senha". Também oferece "Confirmar com chave de acesso" (:10-16), que o doc não cita. Teste: `PasswordConfirmationTest.php:13` (só render). |
| Duas etapas: OTP de 6 dígitos (Flux: otp) | EXISTE | `pages/auth/two-factor-challenge.blade.php:28-35` (`<flux:otp length="6">`); `auth-ui.js:132-163` | O rótulo `label="OTP Code"` está em inglês (sr-only). |
| Duas etapas: "Usar código de recuperação" alterna para texto | EXISTE | two-factor-challenge.blade.php:39-49, 67-73; `auth-ui.js:156-162` (`toggleInput`) | Rótulos atuais: "entrar com um código de recuperação" (lang/pt_BR.json:65). |
| Duas etapas: erro "Código inválido. Confira no app autenticador." | PARCIAL | two-factor-challenge.blade.php:51-55 (só mostra erro de `recovery_code`) | O erro do código do app vem da validação do Fortify, sem texto próprio na view. Teste: `TwoFactorChallengeTest.php:28` (render). |

## Minha conta

| Item | Situação | Onde | Observação |
|---|---|---|---|
| Página com submenu (esquerda no desktop, abas que rolam no celular, conteúdo 640 px) | PARCIAL | `resources/views/components/settings-page.blade.php:10-45`; `pages/settings/layout.blade.php:4`; `Navigation::accountGroups()` (`app/Support/Navigation.php:110-120`) | Submenu existe: lista à esquerda em `lg`, em linha com `overflow-x-auto` abaixo disso. Largura `max-w-4xl` (896 px) e `split` até `2xl:max-w-7xl` (Segurança e Alertas em duas colunas); o doc pede 640 px. Teste: `tests/Feature/Layout/SplitLayoutTest.php:43,68,93`. Itens: Perfil, Segurança, Aparência, Meus alertas (os 4 do doc). |
| Perfil: avatar 96 + "Trocar foto" abre diálogo de recorte circular | PARCIAL | `pages/settings/⚡profile.blade.php:66` (`<x-avatar-uploader>`); `components/avatar-uploader.blade.php:15-62`; `resources/js/avatar-cropper.js:15-54` | O botão se chama "Escolher imagem" (:18); avatar `size="xl"`. Recorte com seleção de aspecto 1 (quadrada, avatar-cropper.js:54), com zoom e setas, não círculo. Também tem "Remover" (:68). Testes: `tests/Feature/Components/AvatarUploaderTest.php:39-51` (textos "Escolher imagem", "Usar esta foto"). |
| Perfil: nome e e-mail | EXISTE | ⚡profile.blade.php:73-78; `updateProfileInformation` :30-48 | Mudar o e-mail zera `email_verified_at` (:41-43), sem efeito prático hoje. |
| Perfil: "Salvar" só aparece depois de uma alteração | MUDA COMPORTAMENTO | ⚡profile.blade.php:80-84 (botão "Salvar" sempre visível) | Exige estado "sujo" (Livewire/Alpine). `tests/Feature/Settings/ProfileUpdateTest.php:14,21,41` chamam `updateProfileInformation` direto e não quebram. |
| Segurança: cartão Senha ("Trocar senha") | EXISTE | ⚡security.blade.php:188-225 | Form sempre aberto (atual, nova, confirmação, `viewable`), botão "Salvar". O doc fala de um cartão com ação "Trocar senha" (provável diálogo): mudança leve de fluxo. `SecurityTest.php:96,115` chamam o método e não quebram. |
| Segurança: cartão Duas etapas com selo Ligada/Desligada e ação | PARCIAL | ⚡security.blade.php:228-266; `⚡two-factor-setup-modal.blade.php`; `two-factor/recovery-codes` | Existem ativar (modal com QR), desativar e códigos de recuperação, mas não há selo Ligada/Desligada: o estado só se vê pelo texto e pelo botão. Textos em inglês via `__()`. |
| Segurança: Passkeys (lista nome, criada em, último uso; Adicionar; remover com confirmação) | EXISTE | ⚡security.blade.php:270-314 (nome, selo do autenticador, "Adicionada :time", "Último uso :time"); `components/passkey-registration.blade.php`; modal de remoção :320-349 | Botão "Adicionar chave de acesso" (lang:8). Datas relativas (`diffForHumans`). O modal de remoção é `flux:modal` próprio, não o `confirm-dialog`. Nome padrão do registro em inglês, "Chrome on Windows" (`auth-ui.js:23-29`). |
| Aparência: segmentado Claro/Escuro/Sistema com miniaturas | PARCIAL | `pages/settings/⚡appearance.blade.php:15-19` (`flux:radio.group variant="segmented"`, com ícones) | Segmentado existe; miniaturas de tema não. Teste: `tests/Feature/Layout/AppearanceTest.php:41` (exige `data-flux-radio-group-segmented` no painel "Tema"). O mesmo seletor está no menu do usuário (`AppearanceTest.php:30`). |
| Aparência: densidade da Fila (Confortável/Compacto) abaixo | PARCIAL | Existe fora da página: `app/Livewire/Account/QueueDensity.php`, `livewire/account/queue-density.blade.php:3` (menu radio em `components/desktop-user-menu.blade.php:29`); `app/Enums/QueueDensity.php` | Função e persistência existem (evento `queue-density-changed`), só no menu do usuário. Mover para a página é troca de lugar. Testes: `tests/Feature/Livewire/QueueDensityTest.php:74` (`test_o_menu_da_pagina_mostra_o_grupo_fila_abaixo_de_sistema`), `Layout/AccountMenuTest.php`. |
| Meus alertas: lista de tipos × interruptores "Na tela" e "Som" (Flux: switch) | MUDA COMPORTAMENTO / PARCIAL | `pages/settings/⚡alerts.blade.php:76-127`; `app/Support/AlertSettings.php`; `resources/js/alerts-rules.js:16-45` | Hoje: 4 interruptores de som (mensagem em ticket meu, ticket novo na fila, atribuído/transferido, SLA), repetição, "Balão do navegador" único, volume e silenciar crítico. O doc pede 5 tipos (SLA estourado, transferido para mim, menção, nova conversa no meu setor, WhatsApp desconectado) com "Na tela" e "Som" cada. Diferenças: (1) menção usa o som de "atribuído" (`alerts-rules.js:34-35`) sem chave própria; (2) WhatsApp desconectado não tem chave própria (toca se algum som estiver ligado, :36-41); (3) "Na tela" por tipo não existe, só o balão global (`wantsBalloon`, :55-61, só WhatsApp caído e SLA estourado); (4) "mensagem em ticket meu" existe e o doc não lista. Mexe em `AlertSettings` (JSON em `users.alert_settings`). Testes: `tests/Feature/Alertas/AlertSettingsPageTest.php:21,43,50,62`, `tests/js/alerts-rules.test.mjs`. |
| Meus alertas: teste de som | EXISTE | ⚡alerts.blade.php:106-113 (botões Comum / SLA / Crítico, evento `alerts-preview`); volume :96-104 | Só visual. |
| Meus alertas: estado da permissão do navegador | PARCIAL | `resources/js/settings-ui.js:94-114` (`desktopAlerts`: ao ligar pede `Notification.requestPermission()`; se negada, desliga) | Pede e reverte, mas não mostra o estado (permitida/bloqueada) nem orienta o desbloqueio. |

## Instalação

| Item | Situação | Onde | Observação |
|---|---|---|---|
| Layout do Acesso + indicador de passos "1 de 3" acima do cartão | PARCIAL | `app/Livewire/Setup/Install.php:21` (`layouts::auth`); `FirstSteps.php:21` (`layouts::setup`, `layouts/setup.blade.php`, `max-w-3xl`) | A instalação usa o layout de Acesso; Primeiros passos usa outro, sem cartão e mais largo (marca e "Sair" no cabeçalho). O indicador existe só em Primeiros passos, como lista de 3 passos (Empresa/Segmento/Canal, `first-steps.blade.php:7-15`), sem o texto "1 de 3". A tela do código não tem indicador. Teste: `FirstStepsTest.php:47` (tela limpa, sem navegação, com Sair). |
| Instalar com código: campo do código (mono, colável) + "Continuar" | MUDA COMPORTAMENTO | `Install.php:43-106`; `livewire/setup/install.blade.php:8-18` | Hoje é um formulário só: código + nome + e-mail + senha + confirmação, botão "Criar administrador". O doc desenha só código e "Continuar", o que implica separar em dois passos. Campo sem fonte mono. Sem `SETUP_CODE` a tela mostra o comando do terminal (:19-24). Testes: `tests/Feature/Setup/InstallTest.php:38,71,79,91,107` (`test_instalacao_usa_campos_do_flux` exige os 5 campos no mesmo formulário). |
| Instalar: erro "Código não reconhecido. Confira o que veio no e-mail de instalação." | PARCIAL | Install.php:62 ("Código inválido."); limite de 5 tentativas por minuto (:54-58) | Texto diferente. O código vem de `SETUP_CODE` no `.env`; não há e-mail de instalação no código, então a frase do doc cita um fluxo que não existe. `InstallTest.php:91` afirma "Código inválido.". |
| Primeiros passos 1 · Empresa: nome, logo (soltar arquivo, prévia ao vivo do monograma) e segmento (cartões de rádio) | PARCIAL / MUDA | `FirstSteps.php:57-90`; `first-steps.blade.php:17-51`; `SetupState::STEPS = ['empresa','segmento','canal']` | Nome e logo ficam na tela Empresa; segmento é um passo separado (botões "Distribuidora" / "Em branco", não cartões de rádio) que aplica o modelo (`ApplySegment`) ao clicar. Juntar os três numa tela muda ordem e gravação: `chooseSegment` é passo próprio com guarda (:75-77). Logo por botão com recorte (`x-avatar-uploader`), sem soltar arquivo. A prévia do monograma usa o nome salvo, não ao vivo. Testes: `FirstStepsTest.php:74,94,114,154,174`, `SetupStateTest.php:44`, `ApplySegmentTest.php`. |
| Primeiros passos 2 · WhatsApp: QR de 240 px com moldura | PARCIAL | `first-steps.blade.php:53-70` → `livewire/settings/channel-card.blade.php:36-48` (QR `size-56` = 224 px; `resources/js/channel-qr.js:9`, `SIZE = 224`) | O passo mostra o mesmo cartão de Canais (Engine, Último evento, importar histórico, "Mais opções"…), mais pesado que o doc. Antes pede o nome da sessão (`principal`) e "Criar canal" (:60-65). Tamanho 224, não 240. Teste: `tests/js/channel-qr-options.test.mjs`. |
| Primeiros passos 2: instruções numeradas ("Abra o WhatsApp › Aparelhos conectados › Conectar aparelho") | PARCIAL | channel-card.blade.php:11 ("Escaneie com o WhatsApp deste número para conectar."); :231 (instrução só no código de pareamento) | Não há lista numerada para o QR. |
| Primeiros passos 2: estado ao vivo Aguardando leitura → Conectando → Conectado | PARCIAL | channel-card.blade.php:22 (`x-status-badge`, `ChannelStatus::label()/tone()`); evento Echo `echo-private:inbox,.channel.status` (`FirstSteps.php:104-120`); poll de 5 s (:27) | O selo muda ao vivo (STARTING / SCAN_QR_CODE / WORKING / FAILED), mas ao conectar o assistente conclui sozinho e vai para a fila (`finish()`, :117-118). Não existe tela "Conectado". Teste: `FirstStepsTest.php:196` (`test_canal_conectado_conclui_e_vai_para_a_fila`). |
| Primeiros passos 2: QR expirado "Gerar outro" | PARCIAL | channel-card.blade.php:14 (botão "Gerar novo QR" com status SCAN_QR_CODE); :67 ("O QR é renovado automaticamente.") | Existe com outro rótulo. Não há estado "expirado" distinto. |
| Primeiros passos 3 · Pronto: resumo, link para a Fila, "Convidar equipe" | NÃO EXISTE | `FirstSteps.php:136-140` (`finish()` marca concluído e redireciona para `inbox`) | Não há tela Pronto, resumo nem "Convidar equipe". O passo 3 do código é "Canal" e termina direto na fila. Há "Pular, conecto depois" (:73), que o doc não cita. Cadastro de usuários existe (`App\Livewire\Settings\Users`, `configuracoes/usuarios`), mas não há fluxo de convite. Teste: `FirstStepsTest.php:209` (`test_pular_conclui_sem_canal`). |
| Restauração de backup: página pública | EXISTE | `routes/web.php:58-60` (`restauracao`, `restauracao/estado`); `RestorePageController`; `resources/views/restore/progress.blade.php`; `resources/js/restore-progress.js` | Independe do banco e da marca, pública de propósito (comentário :6); consulta o estado no Redis a cada 2 s (`RestoreProgress.php`). Mostrar a marca do cliente exigiria ler `CompanySettings` (banco), o que essa página evita. |
| Restauração: barra de progresso com etapa por extenso "Restaurando mensagens · 3 de 5" | PARCIAL | restore/progress.blade.php:22-31; `RestoreProgress::STEPS` (:13-31); `restore-progress.js:16-41` | É uma lista de etapas com marcador (feito / em andamento / aguardando / falhou), sem barra nem contagem "N de M". 7 etapas no restaurar (Conferindo o arquivo → … → Voltando ao ar, com "Recuperando mensagens do WhatsApp" no fim) e outra lista para "Zerar o sistema". Rótulos diferentes dos do doc. |
| Restauração: "Não feche esta página" (aviso) | NÃO EXISTE | Sem texto equivalente | Só aviso visual, simples. |
| Restauração: fim em ok + "Entrar"; falha em danger com o que aconteceu e o que fazer | PARCIAL / MUDA | progress.blade.php:33-41; `restore-progress.js:49-58` | Ao terminar, redireciona sozinho em 2,5 s para `configuracoes.backups` (ou `instalar` no zerar), sem botão "Entrar" e sem estado de sucesso destacado. A falha mostra a mensagem em `text-ink-2` e o marcador "falhou" em `text-danger`, sem bloco danger. Redirecionamento automático vs "Entrar" muda o fluxo. Testes: `tests/Feature/Restore/RestoreStatusTest.php:56-122` (`assertSee('Voltar para o Backup do banco')`, metas `restore-done-url`, `refresh`), `tests/Feature/Backup/Restore/RestoreProgressTest.php`. |


<!-- parte d -->
# Inbox · Fila e Celular (subdivisão 1): inventário doc × código

Caminhos relativos a C:/Projetos/chatbot. Legenda: EXISTE (só visual muda), PARCIAL, NÃO EXISTE (função nova), MUDA (muda comportamento). Testes citados são "prováveis": confirmados por grep de testid/texto, não rodados.

## 1. Fila: cabeçalho

| Item | Situação | Onde | Observação |
|---|---|---|---|
| Título "Fila" | EXISTE | queue.blade.php:13 | Só visual. |
| Segmentado de densidade (bars-3/bars-4) na Fila | PARCIAL | app/Livewire/Account/QueueDensity.php; livewire/account/queue-density.blade.php:2-6; components/desktop-user-menu.blade.php:29 | Densidade existe (users.queue_density, enum QueueDensity, evento `queue-density-changed` que a Fila ouve, Queue.php:97). Hoje é menu radio "Fila" no menu do usuário, não segmentado no cabeçalho da Fila. Mover o controle = mudar de lugar a UI (a função e a coluna ficam). Testes: tests/Feature/Livewire/QueueDensityTest.php (inclui `test_o_menu_da_pagina_mostra_o_grupo_fila_abaixo_de_sistema`) e tests/Feature/Layout/SidebarTest.php se a Fila sair do menu do usuário. |
| Botão primário de ícone "Nova conversa" (pencil-square) | EXISTE | queue.blade.php:16 | Hoje botão sm com ícone `plus` e texto "Nova conversa", dispara `start-conversation`. Só visual (ícone, vira botão de ícone). |
| Resumo de urgência `.urg` (3 colunas, role=status, tempo real) | NÃO EXISTE na Fila | Parente: livewire/inbox/partials/summary.blade.php; Services/Inbox/QueueOverview.php:31-43 | O que há é o resumo da coluna da conversa vazia (sem ticket aberto): "Aguardando N", "Meus N" e "Próximo a atender" (ticket de menor `sla_due_at`). Não está na Fila, não tem classe `.urg` (grep em app.css: nada). Não tem "fora do SLA" (contagem), nem "mais antigo" (a maior espera). `QueueDigest` (app/Support/QueueDigest.php) não inclui nenhum agregado desses. |
| Coluna "N esperando resposta" (abertos, visíveis, `waiting_since` preenchido) | NÃO EXISTE | Ticket.php:203 (`waitingForHuman`: só aguardando+em_atendimento com waiting_since); TicketQueueQuery::counts:112-128 | Não há contagem por `waiting_since`. O número "Aguardando" de hoje conta por STATUS (`aguardando`), não por `waiting_since`. São conjuntos diferentes: ticket em_atendimento sem resposta tem waiting_since e não conta em "Aguardando". |
| Coluna "N fora do SLA" (danger, botão leva a Aguardando + Mais urgente + foco no 1º card) | NÃO EXISTE | Base: Ticket::slaState():342-355 ('estourou' = `sla_due_at` <= agora); Ticket.php:159 | Existe o estado por ticket, não a contagem nem o botão. Não há foco programático no primeiro card (queue-reveal em Queue.php:206 rola até um card por id, é outro caso). Estado "0 em ok com check": novo. |
| Coluna "N min mais antigo" | NÃO EXISTE | — | Não há consulta da maior espera. |
| "Anuncia só quando fora do SLA muda" / "some quando ninguém espera" | NÃO EXISTE | — | Sem equivalente. |
| Segmentado de ordem Mais urgente / Mais recente (fire/clock), sempre visível | MUDA COMPORTAMENTO | queue.blade.php:50-54; Enums/QueueSort.php (label, other); Queue::setQueueSort:230; User::chooseQueueSort (User.php:139); coluna users.queue_sort (default urgente) | A função existe e é salva por pessoa. Hoje: um botão que alterna usando `QueueSort::other()` e **some na aba Encerrados**; o doc diz "sempre visível" (e Encerrados ignora a ordem: ordena por closed_at). Trocar botão por `radio.group` não exige `other()`. Testes: tests/Feature/Inbox/QueueOrderTest.php (`test_botao_de_ordem_mostra_o_modo_atual_e_some_em_encerrados`, usa testid `queue-sort`), tests/Feature/Livewire/QueueRenderCountTest.php (usa setQueueSort/queue-sort). |
| Busca ("Nome, telefone ou protocolo") | PARCIAL | queue.blade.php:15,21-23; resources/js/queue-search.js; Queue::updatedSearch:224; Services/Inbox/TicketTextSearch | A busca existe e funciona (nome, telefone, protocolo, teto de 100). Hoje fica recolhida atrás de um botão de lupa (`queueSearch`, fechar limpa a busca, Esc fecha). O doc a põe sempre visível como campo (e no celular de 44 px). Se virar campo fixo, o botão-lupa e o `queue-search.js` perdem função. Testes: tests/Feature/Inbox/QueueSearchTest.php (`test_a_fila_tem_o_campo_de_busca`, testid `queue-search-field`). |
| Abas Todos / Aguardando / Meus / Encerrados com contadores | MUDA COMPORTAMENTO | queue.blade.php:26-48; TicketQueueQuery::open:93-95, counts:112; Queue.php:42 (`$tab`, #[Url]) | Hoje: radio segmentado Todos/Aguardando/Meus (contadores só em Aguardando e Meus, e só quando > 0) e menu "Mais" com Pendentes e Encerrados. Faltam contadores em Todos e Encerrados (`counts()` só devolve pendentes/aguardando/meus). Encerrados passa de "Mais" para aba fixa. `aguardando` filtra por STATUS aguardando, não por waiting_since. Testes: tests/Feature/Livewire/InboxViewSwitchTest.php (os 4 casos: três visões, Pendentes/Encerrados no Mais, rótulo do botão Mais), tests/Unit/ViewConventionsTest.php (classe dos testids `tab-count-aguardando`/`tab-count-meus`, linhas ~327-328), tests/Feature/Inbox/TicketQueueQueryCountsTest.php (chaves do array). |
| Aba "Pendentes" some; vira grupo recolhido "Na automação" no topo | MUDA COMPORTAMENTO | queue.blade.php:27,84-85,100-106; TicketQueueQuery:93 (`tab === 'pendentes'`), counts `pendentes` | O grupo já existe hoje (ver seção 3), mas no FIM da lista, e a aba `pendentes` (também via `?tab=pendentes` por #[Url]) mostra o bot inline. Remover a aba: link/bookmark antigo com `tab=pendentes` precisa de destino; `$botInline` e o ramo `pendentes` da query deixam de existir. Testes: InboxViewSwitchTest (acima), tests/Feature/Livewire/InboxSectionOrderTest.php, tests/Feature/Inbox/QueueBotSectionTest.php, tests/Feature/Livewire/InboxQueueComponentTest.php. |
| Filtro por etiqueta: chips das mais usadas + "Mais…"; clique filtra, segundo clique limpa; anel accent | NÃO EXISTE (chips) / EXISTE (filtro) | queue.blade.php:56-60; components/tag-picker.blade.php; resources/js/tag-picker.js, tag-filter.js; Queue.php:49 (`$tagId` #[Url]); TicketQueue::withTag | O filtro por etiqueta existe como seletor com busca, escolha única, agrupado "Do contato"/"Da conversa", "Todas" limpa. Não existe fileira de chips nem noção de "mais usadas" na Fila: `Tag::sortedByName` ordena por nome (TicketQueueQuery:52-53); contagem de uso só em Configurações (Livewire/Settings/Tags.php:119, `withCount`). "Mais…" = abrir o seletor atual. Segundo clique limpa: no seletor, é "Todas". Testes: tests/Feature/Livewire/InboxQueueFilterTest.php, tests/Feature/Components/TagPickerTest.php, tests/js/tag-filter.test.mjs (se o seletor for reaproveitado, ficam). |

## 2. Fila: lista

| Item | Situação | Onde | Observação |
|---|---|---|---|
| Ordem "Mais urgente": quem espera vem primeiro, mais antigo antes; depois respondidos pela última mensagem do cliente | EXISTE | TicketQueueQuery::open:100-102 (`waiting_since is null`, `waiting_since`, `coalesce(last_inbound_at, opened_at) desc`, `id`) | Idêntica ao descrito. Teste: QueueOrderTest (`test_mais_urgente_...`). |
| Lista plana, sem as seções "Aguardando · N" e "Em atendimento · N" | MUDA COMPORTAMENTO | queue.blade.php:82-98 (`$sections`, `<h2 sticky>`) | Hoje a lista é AGRUPADA por status (Aguardando, depois Em atendimento), cada grupo com cabeçalho fixo e contagem; a ordem do SQL só vale DENTRO de cada grupo. O doc descreve uma lista só ordenada pela consulta, com um divisor no meio. Então um ticket em_atendimento com espera passaria na frente de um aguardando respondido; hoje não. Testes: tests/Feature/Livewire/InboxSectionOrderTest.php (`test_secoes_da_fila_na_ordem_aguardando_em_atendimento_e_na_automacao`, assertSeeInOrder de "Aguardando ·"/"Em atendimento ·"), QueueOrderTest (se assertSeeInOrder cruza grupos). |
| Divisor "Já respondidos · aguardam o cliente" (só em Mais urgente) | NÃO EXISTE | — | Não há. A fronteira seria `waiting_since` nulo/não nulo (o SQL já ordena assim). Em Mais recente não aparece. |
| Em "Mais recente" a ordem é a última mensagem do cliente, sem divisor | EXISTE | TicketQueueQuery:102; teste QueueOrderTest `test_mais_recente_segue_a_ultima_mensagem_do_cliente` | Só que hoje continua agrupado por status (ver linha acima). |
| Card que recebe mensagem sobe: View Transition 200 ms | EXISTE | app.css:141-168 (`.vt-queue-list`, `::view-transition-*`, 200ms); queue-card.blade.php:13 (`wire:transition`); Queue::messageArrived:178, render:320 (`skipTransition`) | Só visual/mantido; fallback `@supports not` já tratado. |
| Estado vazio "Ninguém esperando" | PARCIAL | queue.blade.php:108-113; components/empty-state.blade.php | Existe vazio ("Nenhum ticket por aqui.", ícone `inbox`), sem ilustração de balões nem frase. É texto/visual. Teste: tests/Feature/Components/EmptyStateScreensTest.php (texto). |
| Filtro sem resultado ("Nada por aqui" + "Limpar filtro") | PARCIAL | queue.blade.php:72-78,108-113 | Só a BUSCA tem vazio próprio ("Nada encontrado para «x»."). Com filtro de etiqueta sozinho e zero resultado cai no vazio genérico "Nenhum ticket por aqui." Não há botão "Limpar filtro" (limpar = "Todas" no seletor, ou fechar a lupa). Testes: QueueSearchTest (`test_sem_resultado_diz_o_que_nao_achou...`, `test_o_termo_digitado_aparece_escapado...`) se o texto mudar. |
| Carregando: 6 skeletons | NÃO EXISTE na Fila | components/skeleton-rows.blade.php (só usado em contacts/index.blade.php:34 e history/index.blade.php:71) | O componente existe, a Fila não tem `wire:loading` nem skeleton no primeiro carregamento (a Fila é renderizada no servidor junto com a página). |
| Erro (Fila não carrega) | NÃO EXISTE | — | Nenhum estado de erro na Fila; falha de rede cai no tratamento global do Livewire (resources/js/livewire-fetch.js, banners). |
| Aviso "Encerrados" mostra só 7 dias / 50 | EXISTE (não citado no doc) | TicketQueueQuery:36-38 | Só registrando: a aba Encerrados do doc herda esse corte e o link "Busca completa" (queue.blade.php:80). |

## 3. Grupo "Na automação" e aba Pendentes

| Item | Situação | Onde | Observação |
|---|---|---|---|
| Grupo recolhido "Na automação" com contagem | PARCIAL | queue.blade.php:100-106 (`<x-disclosure testid="queue-bot-section" title="Na automação · N">`); components/disclosure.blade.php | Já existe, começa recolhido, abre sozinho com busca ou quando o ticket aberto está nele (:101). Diferenças: fica no FIM da lista (doc: topo); visual é `<details>` com título em caixa alta e chevron, não botão largo `bot-soft` com borda tracejada `bot`, ícone `cpu-chip`; `wire:ignore.self` guarda aberto/fechado. Aparece nas abas Todos e Meus; em Aguardando o filtro por status deixa vazio. Testes: tests/Feature/Inbox/QueueBotSectionTest.php (`test_secao_da_automacao_comeca_fechada`, `..._abre_quando_ha_busca`, testid `queue-bot-section`), InboxSectionOrderTest (posição no fim). Mover para o topo muda a ordem testada. |
| Cards do grupo sem linha de metadados | NÃO EXISTE | queue-card.blade.php | O mesmo card completo é usado dentro do grupo (queue.blade.php:102-104). |
| Selo "Na automação" (bot, status Pendente) | PARCIAL | Enums/TicketStatus.php:13-26 (rótulo "Pendente", tom `bot`); components/status-badge.blade.php | Tom `bot` existe; o rótulo do enum é "Pendente" e o grupo da Fila já usa "Na automação". Mudar o rótulo do enum atinge todos os usos (cabeçalho, Histórico, relatórios); testes que leiam "Pendente". Fora desta subdivisão em detalhe, mas vale decisão. |

## 4. Card de ticket (02-componentes.md)

| Item | Situação | Onde | Observação |
|---|---|---|---|
| Card é um `<button>`, `aria-current`, selecionado/hover/foco por dentro | EXISTE | queue-card.blade.php:7-15; app.css:294-306 (`outline-offset: -2px`, hover `--color-muted`) | Barra de 3 px `accent` à esquerda e `shadow-1` do selecionado: não achei; confirmar no CSS (visual). |
| Avatar 36 + selo de canal de 16 px | EXISTE | queue-avatar.blade.php; queue-card.blade.php:46-52 (`size-4`, anel `ring-surface`) | Iniciais com cor estável dos 12 tons de etiqueta: hoje `.queue-avatar` (app.css); conferir se a cor deriva do nome (visual). Selo é sempre desenhado (doc ok). |
| Linha 1: nome truncado + tempo de espera à direita | EXISTE | queue-card.blade.php:56,68 | Tempo = `relativeTime` (resources/js/relative-time.js, a cada 30 s) com o mesmo texto de App\Support\WaitLabel::narrow ("há 12 min."). O doc mostra "13 min" sem "há": texto novo; manter paridade servidor/JS (os dois precisam mudar juntos). Teste: tests/Js/relative-time (tests/js) e tests/Unit de WaitLabel se existirem. |
| Tempo colorido por SLA, sempre com número | PARCIAL | queue-card.blade.php:44,67-68; Ticket::slaState:342 | Hoje só COR de texto: estourado = `text-danger font-semibold`, perto = `text-warn`, normal = `queue-time` (cinza `ink-3`, app.css:305). Falta: verde `ok` dentro do SLA, fundo `warn-soft`/`danger-soft`, ícones `clock`/`exclamation-triangle`. O sr-only diz "SLA estourado"/"Perto de estourar", não "N min de espera". Limiar do âmbar: SlaClock WARN_RATIO = 0.75 (Services/Inbox/SlaClock.php:32); o doc fala "A 80 %" e o exemplo "12 de 15 min" (=0,8): divergência de regra, não só visual. Testes: tests/Feature/Livewire/InboxQueueCardTest.php, tests/Feature/Sla/InboxSlaTest.php (testids `card-time`, `card-sla`), ViewConventionsTest:325. |
| Já respondido: "respondido" em ink-3 no lugar do tempo | NÃO EXISTE | queue-card.blade.php:39,68 | Hoje, sem espera, o card mostra o tempo da última mensagem do cliente (`waiting_since ?? last_inbound_at ?? opened_at`) em cinza. Nenhum texto "respondido". |
| Linha 2: prévia da última mensagem + selo de não lidas | EXISTE | queue-card.blade.php:87-96; TicketQueueQuery::PREVIEW_SQL:28-33 | Prévia (texto ou nome do tipo; "Apagada · ") e selo (`x-unread-badge`, 99+ já). Selo: o sr-only hoje é "mensagens não lidas: N" (doc: "N não lidas"), texto. Teste: InboxQueueCardTest (`card-unread`). |
| Prévia em `ink` quando há não lidas | NÃO EXISTE (visual) | queue-card.blade.php:88-91 | Sempre `text-ink-2`; trivial, só estilo. |
| "Você: …" quando a última mensagem é da equipe | NÃO EXISTE | TicketQueueQuery::PREVIEW_SQL (só `body`/tipo; não lê `direction`) | A prévia não distingue quem mandou. Exige ler a direção/autor da última mensagem na subconsulta da fila e entrar no `QueueDigest::ticket` (app/Support/QueueDigest.php:41-61), senão o digest não detecta a mudança. Função nova de dados. |
| "digitando…" em accent-content itálico com 3 pontos animados | PARCIAL | queue-card.blade.php:59,89; resources/js/client-presence.js:7 (`digitando: 'digitando…', gravando: 'gravando áudio…'`); store `clientPresence` | Existe, texto e cor `text-accent-content font-medium`; sem itálico nem pontos animados (visual). No modo compacto o "digitando…" ocupa o lugar do horário (:58-60), diferente do doc (as linhas 1 e 2 viram uma). Teste: tests/js/queue-presence.test.mjs, `card-typing` em InboxQueueCardTest. |
| Linha 3: estado · setor (borda line) · até 6 etiquetas · responsável (`user` + nome, "Você") | PARCIAL | queue-card.blade.php:73-85,103-113 | (a) Estado: só `sr-only` (queue-card.blade.php:103); o rótulo visível é o cabeçalho da seção. Com lista plana ele passa a ter de aparecer no card: muda o card. (b) Setor: chip `bg-canvas` sem borda, só quando `showSector` (QueueOverview::showSector:19: > 1 setor recebendo e lista mistura setores); doc não diz condição. (c) Etiquetas: até 6 + "+N" já (contato retangular, conversa pílula). (d) Responsável: só primeiro nome, em linha própria, sem ícone, SOME na aba Meus (:42), sem "Você". |
| Responsável "Você" quando é a pessoa | NÃO EXISTE | queue-card.blade.php:104-113 | Hoje mostra o próprio nome (fora da aba Meus). |
| Modo compacto: linha 3 some, linhas 1 e 2 viram uma (44 px) | PARCIAL | queue-card.blade.php:14,58-60,69-71,86; app.css:290-295 (`.queue-card--compact`); Account/QueueDensity.php | Compacto hoje só esconde a prévia (@unless $compact) e põe o selo de não lidas na linha 1; etiquetas, setor e responsável continuam. Regra #173 citada no código (selo nunca some). Testes: InboxQueueCardTest, QueueDensityTest. |
| "Selo de não lidas" 20 px accent, 99+ | EXISTE | components/unread-badge.blade.php | Só texto sr-only. |
| Etiqueta (chip): contato retângulo cheio / conversa pílula com contorno | EXISTE | components/tag-chip.blade.php | Hoje contato `rounded` e conversa `rounded-full` com borda `--tag-line`/50 e fundo/15. Raio/altura: visual. "×" do chip é do painel (outra subdivisão). |
| Cadeado "não fecha sozinho" e alarme silenciado no card | EXISTE (não citado no doc) | queue-card.blade.php:61-66 (`x-keep-open-lock`, `x-sla-alarm-muted`) | O doc não os cita; o redesenho precisa decidir se mantém no card (perda silenciosa de função se ficarem de fora). |
| Linha de canal/número (`card-meta`) | EXISTE (não citado no doc) | queue-card.blade.php:97-101 (`showChannel`: mais de um número ativo) | Mesma observação: sumiria do card se o doc for seguido ao pé da letra. |
| Cards da aba Encerrados | EXISTE (não citado no doc) | queue-card.blade.php:16-31 (`$closedCard`: avatar, nome, data, estado, protocolo, motivo) | Variante própria; o doc só descreve o card aberto. |

## 5. Celular

| Item | Situação | Onde | Observação |
|---|---|---|---|
| Tela 1: Fila em tela cheia no celular, conversa em outra tela | EXISTE | queue.blade.php:2-7 (`hiddenWhenOpen`, `data-hide-below-lg`); resources/js/ticket-details.js:63-84; inbox.blade.php:7,41 (`grid-cols-1 lg:grid-cols-...`, conversa `hidden lg:flex` sem ticket) | Abaixo de `lg` mostra uma coluna por vez. Teste: tests/js/queue-presence.test.mjs. |
| Barra superior (56 px, monograma, título, busca, sino) | PARCIAL | layouts/app/sidebar.blade.php:59-61 | Hoje: cabeçalho `lg:hidden` só com o botão de gaveta (hambúrguer); o resto vai na gaveta lateral. Sem monograma/título/busca/sino ali. Não é desta subdivisão em detalhe (navegação global). |
| Barra inferior (Fila, Contatos, Histórico, Mais; selo vermelho de atrasados) | NÃO EXISTE | sidebar.blade.php | Celular usa gaveta (`flux:sidebar`), não barra inferior. O selo de "atrasados" também exigiria a contagem fora do SLA (ver seção 1). Testes de navegação: tests/Feature/Navigation/*, tests/Feature/Layout/SidebarTest.php. |
| Resumo de urgência, segmentado de ordem de 40 px, busca de 44 px, abas rolando, lista | NÃO EXISTE / PARCIAL | ver seção 1 | Abas hoje cabem num radio fixo + "Mais" (não rolam). Alvos de 40/44 px: visual. |
| FAB "Nova conversa" 56 px acima da barra inferior | NÃO EXISTE | queue.blade.php:16 | Hoje o botão "Nova conversa" está no cabeçalho da Fila (visível no celular também). FAB e barra inferior dependem um do outro. |
| Tela 2: barra com Voltar, nome e estado, Assumir/Encerrar primário 44 px, "Mais ações e detalhes" (ellipsis-vertical) | PARCIAL | partials/header.blade.php:7,64-115 | Existe: botão Voltar (`arrow-left`, `wire:click="deselect"`, só abaixo de `lg`), nome + selo de estado, Assumir, Encerrar, menu "Mais ações" (`ellipsis-horizontal`, só com "Não fecha sozinho"/"Silenciar alarme"; Transferir e Detalhes ficam fora do menu). Falta: tocar no nome abrir detalhes; consolidar Transferir/Detalhes no menu "Mais ações e detalhes". O cabeçalho é um bloco multi-linha (flex-wrap), não barra enxuta. Teste: tests/Feature/Livewire/InboxHeaderTest.php (`Voltar para a lista`, `Detalhes`). |
| Linha com tempo de SLA e protocolo | EXISTE | header.blade.php:18-36 (`header-sla`, `x-conversation-header-line`) | Texto hoje: "Responder até ..."/"SLA estourado: venceu ..." (BusinessHours::whenLabel), não "Espera 13 min · SLA 15 min". Copy da subdivisão da Conversa. |
| Compositor de uma linha | NÃO ENTRA aqui | partials/composer.blade.php | Outra subdivisão. |
| Tela 3: detalhes em folha (Transferir/Encerrar 48 px, etiquetas, ticket, anteriores) | PARCIAL | components/ticket-details.blade.php:3-17 (`sheet` = `fixed inset-0 z-40`, botão "Voltar à conversa"); ticket-details.js (`trapped`, `closeSheet`) | Hoje o painel vira TELA CHEIA abaixo de `2xl` (nota: não só abaixo de `lg`), com botão Voltar, foco preso (`x-trap`) e Esc fecha. Não é folha de 88 % com alça, arrasto e véu. Transferir/Encerrar NÃO estão dentro dos detalhes: ficam no cabeçalho da conversa. Testes: tests/js/ticket-details-trap.test.mjs, tests/js/storage-blocked.test.mjs, InboxHeaderTest. |
| Transferir, Encerrar e Nova conversa como folha (não modal central) | MUDA COMPORTAMENTO | partials/transfer.blade.php:2, close.blade.php (formulários inline sob o cabeçalho, `$panel`); livewire/inbox/new-conversation.blade.php:6 (`<flux:modal name="new-conversation" class="w-full max-w-lg">`) | Hoje Transferir e Encerrar são painéis embutidos (resources/js/inbox-panel.js: foco, Esc, devolve foco ao botão), NÃO modais. Nova conversa é modal Flux. O doc pede modal 480/440 px no desktop e folha no celular. Mudança de padrão de interação; `inboxPanel` e `hasTypedText` (Esc não descarta texto) precisam sobreviver. Testes: tests/Feature/Livewire/NewConversationModalTest.php, tests/js/new-conversation-replay.test.mjs, testes de Transferir/Encerrar (tests/Feature/Inbox/CloseWithSummaryTest.php e afins; detalhado na subdivisão dos Diálogos). |
| Voltar do sistema fecha a folha antes de sair da conversa | NÃO EXISTE | resources/js (nenhum `pushState`/`popstate`/`history`); Inbox.php:80,109 (`select`/`deselect` sem URL) | O ticket aberto NÃO está na URL (só `tab` e `tagId` são #[Url] na Fila), então o botão Voltar do celular sai do Inbox. Hoje o "voltar" é só o botão da tela (`deselect`) e o Esc da folha. |


<!-- parte e -->
# Parte E: Inbox (subdivisão 2: Conversa, Diálogos, Painel de detalhes) e componentes de conversa

Fontes: `03-telas.md` (Inbox › Conversa, Diálogos, Painel de detalhes) e `02-componentes.md` (Bolhas, Compositor, Avatar, Selo de status, Diálogo de confirmação, Toast). Verificado no código em 10/12/2026 (somente leitura). Caminhos abaixo são relativos a `C:\Projetos\chatbot`. `V` = `resources/views/livewire/inbox`.

Legenda: EXISTE (só visual muda), PARCIAL, NÃO EXISTE, MUDA COMPORTAMENTO.

## 1. Conversa: cabeçalho

| Item | Situação | Onde | Observação |
|---|---|---|---|
| Avatar 40, nome 16/600, selo de estado | EXISTE | V/partials/header.blade.php:8-13 | `x-avatar size="lg"`, `x-status-badge`. Só visual. |
| Linha: protocolo mono, telefone, setor, responsável | EXISTE | header.blade.php:35; components/conversation-header-line.blade.php:9-17 | Setor e responsável são chips; canal some em coluna estreita. |
| Tempo de espera com cor de SLA ("Espera 13 min · SLA 15 min") | PARCIAL | header.blade.php:21-34 | Hoje mostra "Responder até <quando>" ou "SLA estourado: venceu <quando>" (vermelho, amarelo, neutro). Não existe o texto "Espera N min · SLA N min". Mudar o texto é só apresentação, mas `TicketDetailsBlocksTest`/`InboxHeaderTest` leem o `header-sla`. |
| Botões por estado: Sem responsável = Assumir (primário), Transferir, Encerrar | PARCIAL | header.blade.php:69-75, 110-114; app/Policies/TicketPolicy.php:24-56 | Os três botões existem, mas cada um é filtrado por permissão: Transferir só com `can_transfer`/supervisor/admin (ou ticket pendente); Encerrar só para o responsável ou supervisor/admin, então atendente sem responsável no ticket não vê Encerrar. Assumir só aparece em `aguardando` (`inHumanQueue`). O doc mostra os três sempre. |
| Com responsável = Transferir, Encerrar (primário) | PARCIAL | header.blade.php:113 | Hoje Encerrar é `variant="primary"` nos dois estados, inclusive junto do Assumir (dois primários). O doc quer um primário por contexto: muda hierarquia visual, não regra. |
| Encerrado = "Só os detalhes" | EXISTE | TicketPolicy.php:41-56 (close/transfer negam `ENCERRADO`; claim exige `aguardando`) | Sem botões de ação em encerrado, só o de detalhes. |
| Botão de detalhes `view-columns`, `aria-pressed`, sempre à direita | PARCIAL | header.blade.php:65-66; resources/js/ticket-details.js:9-51 | Hoje é `information-circle`, fica à esquerda dos outros botões, usa `aria-expanded` (não `aria-pressed`), e abaixo de 2xl é um botão com texto "Detalhes" que abre folha por cima. Troca de ícone/atributo/posição: visual e a11y. |
| Extras do código que o doc não menciona | PARCIAL | header.blade.php:7, 14-16, 49-61, 77-108 | Voltar (<lg), cadeado "não fecha sozinho", iniciais de colegas vendo a conversa, botão **Tomar** (com confirmação), menu "Mais ações" (Não fecha sozinho, Silenciar alarme do SLA), motivo e resumo do encerramento dentro do cabeçalho. Ver Decisões. |

## 2. Conversa: faixas

| Item | Situação | Onde | Observação |
|---|---|---|---|
| Faixa "Automação atendendo": "Se você responder, assume a conversa." | MUDA COMPORTAMENTO | V/inbox.blade.php:40-42; V/partials/composer.blade.php:185-186; TicketPolicy.php:24-37 | Hoje, ticket `pendente` (na automação) mostra a faixa "Em triagem automática: a Automação ainda conduz esta conversa. Você pode ler e transferir.", **não há compositor** ("Em triagem automática. Transfira para um setor...") e não há Assumir (`claim` exige `aguardando`; `reply` exige `em_atendimento` com responsável). A frase do doc promete que responder assume a conversa a partir da automação: isso é função nova. Testes que quebram: `tests/Feature/Livewire/InboxPendingTest.php` (`test_pendente_abre_sem_caixa_de_resposta_e_com_transferir`: `assertSee('Em triagem automática')`, `assertDontSee('Assumir')`), `tests/Feature/Livewire/InboxAttachmentsTest.php`, `tests/Feature/Inbox/ClaimOnReplyTest.php`, `tests/Feature/Inbox/PanelAbilitiesAndCardTicketTest.php`, `tests/Feature/Inbox/TicketPolicyTest.php`. Se for só trocar o texto da faixa, é visual e só o InboxPendingTest quebra. |
| Faixa Encerrado (`ok`): "Encerrado · motivo. Se o cliente escrever de novo, abre um ticket novo." | PARCIAL | header.blade.php:37-46; composer.blade.php:181-182 | Motivo e resumo hoje ficam no cabeçalho (selo neutro + texto) e o rodapé diz "Ticket encerrado. Somente leitura." Não existe faixa própria nem a frase sobre ticket novo (essa frase existe só no painel Encerrar, partials/close.blade.php:5). |
| Faixas globais | EXISTE | resources/views/livewire/alerts/banner.blade.php | Fora do meu recorte (ver parte de Shell). |
| Avisos do código sem faixa no doc | PARCIAL | inbox.blade.php:44-52 | "Voltar ao ticket anterior" e `$notice` (alerta amarelo para corrida de assumir/transferir/encerrar). Continuam necessários. |

## 3. Conversa: lista de mensagens

| Item | Situação | Onde | Observação |
|---|---|---|---|
| Fundo `talk` | EXISTE | inbox.blade.php:54; resources/css/app.css:29, 93 | Token já existe. |
| Primeira página com 50, "Ver mensagens anteriores" no topo (xs) | EXISTE | app/Services/Inbox/TranscriptQuery.php:22 (`PAGE = 50`); V/transcript.blade.php:82-89 | Botão hoje é `size="sm"` com texto "Ver anteriores" (`data-testid="load-older"`); há teto (`capped`) com texto sobre Histórico. Só texto/tamanho. |
| Divisor de dia | EXISTE | V/timeline.blade.php:9-13 | Hoje é texto entre duas linhas, não pílula `surface` com borda. Visual. |
| Eventos de sistema (transferência, assumiu, encerrou) como linha central | NÃO EXISTE | V/timeline.blade.php (só `day`, `note` e mensagem); app/Services/Inbox/TranscriptTimeline.php; resources/views/components/ticket-details.blade.php:57-70 | Existe `TicketEvent` e a "Linha do tempo" do painel de detalhes, mas só no Histórico (`readonly`, `history/index.blade.php:161`). Na conversa do Inbox não aparece nenhum evento. Mostrar no fluxo da conversa é função nova. |
| "Fulano está digitando…" no fim da lista | EXISTE | inbox.blade.php:59-62 (cliente, `$store.clientPresence`); composer.blade.php:20 (colega, `$store.ticketPresence.typingText`) | O do cliente é uma bolha pulsando no fim; o doc quer o mesmo. |

## 4. Bolhas (02-componentes › Bolhas)

| Item | Situação | Onde | Observação |
|---|---|---|---|
| Cliente: `surface` + borda `line`, esquerda | EXISTE | resources/css/app.css:342-362 (`.bubble*`); V/timeline.blade.php:28 | Visual. |
| Equipe: `bubble-out`, rótulo com nome, repete só quando muda o autor | EXISTE | app.css:27, 342; timeline.blade.php:39-41 (`$row->author`, `$row->continues`) | Visual. |
| Automação: `bot-soft` + borda `bot` 25 %, rótulo `cpu-chip` + "Automação" | PARCIAL | timeline.blade.php:43-47; app.css:343 | Hoje o rótulo é "AUTOMAÇÃO · RESPOSTA AUTOMÁTICA" (mono, caixa alta) sem ícone, e sem borda. Testes leem o texto: `tests/Feature/Livewire/BubbleColorsTest.php` ("resposta automática"). |
| Pelo celular da empresa: borda tracejada 1,5 px, `device-phone-mobile` | PARCIAL | timeline.blade.php:49-53; app.css:344 | Existe com borda tracejada de 1 px e ícone, texto "Enviada pelo celular" (doc: "Pelo celular da empresa"). Testes: `InboxTest.php:265`, `BubbleColorsTest`, `InboxTranscriptTest` assertam "Enviada pelo celular". |
| Nota privada: `warn-soft`, `lock-closed`, "Nota privada · Nome · só a equipe vê", centro 86 % | PARCIAL | V/note.blade.php:2-10 | Existe (modelo próprio `TicketNote`, cartão âmbar no fluxo), mas o rótulo é "NOTA INTERNA · Nome · dd/mm hh:mm" e ocupa a largura toda (não centrada em 86 %). Mudar o rótulo para "Nota privada" quebra `tests/Feature/Livewire/InboxNotesTranscriptTest.php:88,100,113`, `BubbleColorsTest.php` e `tests/Feature/Timeline/TicketTimelineTest.php`. Extra no código: botão "Apagar" do autor (com Desfazer, `TranscriptPage.php:88`). |
| Texto | EXISTE | timeline.blade.php:77-95 | Com formatação WhatsApp (`WhatsAppText`). |
| Foto até 240 px, `radius-md` | PARCIAL | V/media.blade.php:38-54 | Hoje 288 px (`w-72`), altura máx. 320, com prévia ampliada ao clicar. Medida diferente. |
| Vídeo vertical e horizontal, play 44 px, duração sobreposta | PARCIAL | media.blade.php:64-71 | Vídeo usa `<video controls>` nativo (9:16 em 176 px, 16:9 em 288 px); não há play desenhado nem duração sobreposta. A hora fica sobreposta. |
| Áudio: play `accent`, onda, duração, 1×/1,5×/2× | EXISTE | V/audio-player.blade.php:50; resources/js/audio-player.js:9 (`SPEEDS = [1, 1.5, 2]`) | Só visual. |
| Documento: ícone 40×48 `danger-soft` para PDF, "PDF · 182 KB · 1 página", Baixar | PARCIAL | media.blade.php:72-121; app/Support/MediaPresentation.php | Existe cartão com selo colorido 34 px por tipo (não só PDF), "TIPO · tamanho", botões Abrir (só PDF, prévia) e Baixar. Não mostra número de páginas. |
| Figurinha sem bolha, 112 px | PARCIAL | media.blade.php:29-36; MessageView.php:144-150 | Sem bolha já existe; tamanho hoje 160 px. |
| Localização (mapa estático desenhado e endereço) | EXISTE | V/location.blade.php | SVG inline, abre Google Maps. |
| Contato (avatar, nome, telefone, "Conversar") | EXISTE | V/contact.blade.php | Também tem "Adicionar aos contatos" (extra, manter). |
| Visualização única ("Só abre no celular da empresa") | PARCIAL | media.blade.php:12-19 | Existe (ícone `eye-slash`), texto diferente e mais longo. |
| Citação (caixa interna, nome em `quote`) | EXISTE | timeline.blade.php:55-59; V/quote-preview.blade.php; app.css:28 | Clicável (salta para a original). |
| Reação (pílula sobreposta à borda de baixo) | EXISTE | V/reactions.blade.php | Visual. |
| Editada ("editada ·" antes da hora) | EXISTE | V/message-time.blade.php:16-18 | Extra: lista "Antes:" com o texto anterior (timeline.blade.php:97-105), não citada no doc. |
| Apagada (bolha tracejada, `no-symbol`, itálico `ink-3`) | PARCIAL | timeline.blade.php:61-65 | Ícone e itálico existem; sem bolha tracejada. Textos distintos ("apagada pelo atendente/no celular/pelo cliente") são regra a manter. |
| Rodapé: hora 12 tabular e tiques | PARCIAL | message-time.blade.php:5-23; app/Services/Inbox/MessageView.php:101-111 | Tiques são texto/glifos (✓, ✓✓, … , ⏳) com `aria-label`; o doc quer ícones (`clock`, tiques, `exclamation-circle`). Estado extra no código: Fila ("Aguardando conexão", ⏳) + aviso "Aguardando o WhatsApp reconectar..." (timeline.blade.php:117-121), que o doc não lista. |
| Falhou: "Não foi enviada. Tentar de novo" | MUDA COMPORTAMENTO (leve) | timeline.blade.php:111-131; Inbox.php:274-290; app/Services/Inbox/ResendTicketMessage.php | Hoje: motivo da falha em vermelho (`failure_reason`) + botão "Reenviar"; quando a mensagem pode já ter saído (`confirm`) o botão abre diálogo "Reenviar mesmo assim?" e o servidor confere de novo. Trocar para "Tentar de novo" é só texto, mas a confirmação não pode sumir. Testes: `tests/Feature/Inbox/OutboxResendTest.php`, `tests/Unit/ViewConventionsTest.php`. |
| Eventos de sistema e divisor de dia | ver seção 3 | | |
| Menus por bolha (reagir, responder, copiar, editar, apagar, dados) | PARCIAL | V/transcript.blade.php:45-77 | Existem e não aparecem no doc de componentes. Preservar. |

## 5. Compositor (02-componentes › Compositor)

| Item | Situação | Onde | Observação |
|---|---|---|---|
| Segmentado "Mensagem / Nota privada" | PARCIAL | V/partials/composer.blade.php:116-122 | Existe, mas a aba chama-se "Responder" (não "Mensagem") e é `role="tablist"` próprio, não `flux:radio.group`. Testes: `InboxComposerModeTest` usa `data-testid=mode-reply/mode-note` e "Nota privada"; `composer-tab-keys.test.mjs`. |
| Dica "Enter envia · Shift+Enter quebra a linha" | NÃO EXISTE (como texto) | composer-mode.js:453 (comportamento existe); composer.blade.php:178 | O comportamento existe, o texto da dica não. Em nota já há "Só a equipe vê. O cliente não recebe esta nota. Digite @ para avisar um colega." (frase maior que a do doc). |
| Nota: caixa `warn-soft` + borda `warn-line`, botão "Salvar nota" | EXISTE | composer.blade.php:14, 176 | Rodapé inteiro troca de cor; botão "Salvar nota" existe. Só visual. |
| Barra: Anexar, Emoji, Respostas rápidas, Mencionar, Gravar áudio, Enviar | PARCIAL | composer.blade.php:126-176 | Anexar (só no modo mensagem), Emoji, Respostas rápidas (`bolt`, e "/" no texto), Gravar e Enviar existem. **Mencionar**: não há botão `at-symbol`; só o "@" no texto em modo nota (`mention-list`, `NoteMentions`). Enviar não fica "desabilitado com texto vazio": o botão de Gravar aparece no lugar até haver texto (`x-show="... filled"`). |
| Respostas rápidas: popover acima, atalho mono, setas/Enter/Esc | EXISTE | composer.blade.php:132-146, 151-156 | Dois caminhos (botão e "/"). Testes: `InboxQuickRepliesButtonTest`, `InboxComposerLayoutTest`, `tests/js/composer-quick-replies.test.mjs`. |
| Respondendo citando: faixa "Respondendo a Nome", prévia e × | EXISTE | composer.blade.php:23-30 | Visual. |
| Anexos como chips com nome, tamanho e × | EXISTE | composer.blade.php:55-69 | Visual. |
| Gravando: Descartar, ponto pulsante, tempo, onda, "Enviar áudio" | PARCIAL | composer.blade.php:78-99; resources/js/voice-recorder.js | Fluxo hoje em duas fases: gravando (ponto, tempo, "Descartar", "Parar") e prévia (player nativo, "Regravar", "Descartar", "Enviar"). Não há onda ao vivo nem "Enviar áudio" em um passo. Se o doc exige um passo só, muda o fluxo; testes: `InboxVoiceTest`, `tests/js/voice-recorder.test.mjs`. |
| "Assuma o ticket para responder. Paula também está aqui" + Assumir | EXISTE | composer.blade.php:33-41; resources/js/ticket-presence.js:226 (`colleagueLabel`) | Já é assim: só aparece com colega vendo e campo vazio. |
| Sem colega, enviar já assume (`ReplyClaim`) | EXISTE | app/Services/Inbox/ReplyClaim.php:1-45; Inbox concern ComposesMessages | Comportamento atual. Testes: `tests/Feature/Inbox/ClaimOnReplyTest.php`. |
| Celular: linha única com anexar, texto, rápidas e microfone (enviar redondo com texto) | PARCIAL | composer.blade.php:132-135, 171-176 | Já há adaptação por `@container` (gatilho "+" em coluna estreita, microfone vira Enviar com texto). Alvos de 44 px e a linha única precisam de verificação visual (não verificado). |
| Estados sem compositor | EXISTE | composer.blade.php:181-190 | Textos: "Ticket encerrado. Somente leitura.", "Canal desativado. Reative para responder.", "Só o responsável responde este ticket." Não estão no doc; preservar. |

## 6. Diálogos

| Item | Situação | Onde | Observação |
|---|---|---|---|
| Transferir como modal de 480 px | MUDA COMPORTAMENTO | V/partials/transfer.blade.php:1-44; Inbox.php:169-185 (`openPanel('transfer')`); inbox.blade.php:34-38 | Hoje é **painel inline** entre o cabeçalho e a conversa (`x-data="inboxPanel"`), não modal. Virar modal muda foco, Esc, `panel` travado. Testes: `tests/Feature/Livewire/InboxRoutingTest.php` (assertSee "Transferir para o setor", "Pessoa (opcional)", linhas 65 e 193), `InboxPanelSelectsTest.php`, `InboxPendingTest.php:85-94`, `tests/js/inbox-panel.test.mjs`, `inbox-panel-focus.test.mjs`. Os testes de estado (`call('openPanel','transfer')`, `set('transferSectorId')`, `call('transfer')`) sobrevivem se os nomes forem mantidos. |
| Setor em 3 opções-cartão (radio) | MUDA COMPORTAMENTO | transfer.blade.php:8-17; TicketPanel.php:181-184 | Hoje é um `flux:select` com todos os setores que recebem (`receivingTickets`, ordem `menu_order`), não "3 opções": o número de setores é configurável. Setor atual desativado entra como primeira opção "(atual)". Cartões fixos em 3 não funcionam com N setores. |
| "Para quem": "Qualquer pessoa do setor" (volta para a fila) | EXISTE | transfer.blade.php:21 | Opção "Ninguém: vai para a fila do setor". Só texto. |
| Pessoas com selo Online ou Ausente | PARCIAL | transfer.blade.php:22-35; resources/js/team-presence.js:73-93 (`onlineOptions`) | Lista por setor + grupo "Supervisão", com "N em atendimento"; Online vira texto " · online". **Não existe "Ausente"** (só online ou nada). Selo colorido exige trocar `<select>` por lista própria. |
| Visibilidade de "Para quem" | EXISTE | Inbox.php:217-219; TicketPolicy.php:61-64 (`transferToPerson`) | Só quem tem `can_transfer` ou é supervisor/admin vê a lista de pessoas. O doc não diz isso: manter. |
| "Nota para quem recebe (opcional)" | PARCIAL | transfer.blade.php:40 | Existe como "Nota (opcional, só para a equipe)", máx. 500. Texto muda. |
| Confirmar faz toast "Transferido para Setor · Pessoa" | NÃO EXISTE | Inbox.php:205-235 | Sucesso é silencioso (despacha `ticket-moved`; só falha põe `$notice`). Toast de sucesso é novo; não há teste de toast para transferir. |
| Regras do servidor `TicketPanel::transferRules` | EXISTE | app/Services/Inbox/TicketPanel.php:51-69 | Manter sem mudança. Testes: `InboxRoutingTest`, `InboxPanelSelectsTest`, `tests/Feature/Inbox/HandOverTicketTest.php`, `TransferDeadlockRetryTest.php`. |
| Encerrar como modal de 440 px | MUDA COMPORTAMENTO | V/partials/close.blade.php:1-26; Inbox.php:237-268 | Também é painel inline hoje. Mesmos testes de ciclo: `tests/Feature/Inbox/CloseWithSummaryTest.php`, `ClaimAndCloseTest.php`, `InboxPanelSelectsTest.php`. |
| Título "Encerrar a conversa com Nome?" | PARCIAL | close.blade.php:5 | Hoje "Encerrar PROTOCOLO. A próxima mensagem do cliente abre um ticket novo." Só texto. |
| Motivo em lista de opções (radio), de `close_reasons`, na ordem configurada | PARCIAL | close.blade.php:9-14; TicketPanel.php:121-124 (`active()->ordered()`) | A fonte e a ordem já são as do doc. A UI é um `flux:select`, não radio. `CloseWithSummaryTest::test_o_painel_lista_so_os_ativos_na_ordem...` (assertSeeInOrder) cobre a ordem. |
| Resumo obrigatório se o motivo pede, descrição diz isso | EXISTE | close.blade.php:18-24; TicketPanel.php:79-92 (`requiresSummary`) | Já diz "Obrigatório para este motivo." Hoje, quando opcional, fica atrás de "Adicionar resumo" (`x-show`), o doc mostra o campo sempre. |
| Nota em `muted`: "O cliente não recebe aviso..." | PARCIAL | close.blade.php:5 | A frase sobre ticket novo existe; "O cliente não recebe aviso" não (e vale conferir: hoje o encerramento manual não manda mensagem; ver CloseTicket, não verificado). |
| Botão Encerrar desabilitado sem motivo | MUDA COMPORTAMENTO | close.blade.php:16; Inbox.php:248-251 | Hoje o botão fica ativo e o servidor devolve erro "Escolha o motivo do encerramento." (`closeReasonId`). Desabilitar na tela não muda a regra; os testes de servidor (`CloseWithSummaryTest::test_o_painel_nao_encerra_sem_motivo`) continuam valendo. |
| Sem vermelho (não destrói) | EXISTE | close.blade.php:16 | Botão é primário. |
| Toast ao encerrar | EXISTE | Inbox.php:263 | "Ticket PROTOCOLO encerrado." (success). |
| Nova conversa (440 px): contato ou telefone (busca e cria), setor e primeira mensagem | PARCIAL | V/new-conversation.blade.php:6-77; app/Livewire/Inbox/NewConversation.php | Existe como `flux:modal` `max-w-lg` (512 px, não 440). Busca por nome/telefone/e-mail, telefone novo + nome opcional, setor, primeira mensagem. **Tem um campo a mais, "Canal"** (com canais "fora do ar" desabilitados), não citado no doc. Botão "Iniciar conversa". Testes: `tests/Feature/Livewire/NewConversationModalTest.php`, `tests/Feature/Inbox/StartConversationTest.php`. |
| Diálogo de confirmação (Flux modal, 440, `radius-xl`, `shadow-3`, pergunta, caixa `danger-soft`, "Isso não pode ser desfeito.") | PARCIAL | resources/views/components/confirm-dialog.blade.php; resources/js/confirm-dialog.js | É um `<dialog>` nativo único (`max-w-md` = 448 px, `rounded-xl`), acionado por `data-confirm`, `data-confirm-label`, `data-confirm-tone` (primary/danger). Não usa Flux modal, não tem caixa `danger-soft` nem a frase final. Testes: `tests/Feature/Components/ConfirmDialogTest.php`, `tests/js/confirm-dialog.test.mjs`. |
| Toast (Flux toast, fundo `ink`, 360 px, centro embaixo, 6 s, Desfazer) | PARCIAL | resources/views/layouts/app/sidebar.blade.php:71-74 (`flux:toast.group`); app/Livewire/Inbox/Inbox.php:263; TicketTags.php:88; TranscriptPage.php:88 | O Flux toast já é usado, com ação "Desfazer" (nota apagada 8 s, etiqueta removida 6 s). Posição, cores e `role` são do Flux padrão (não verificado). Duração hoje 6 s a 8 s conforme o caso. |

## 7. Painel de detalhes

| Item | Situação | Onde | Observação |
|---|---|---|---|
| Painel de 320 px, alternável | EXISTE | V/inbox.blade.php:8 (`--details-w,320px`); components/ticket-details.blade.php:7-17; ticket-details.js | Abaixo de 2xl abre como folha por cima da conversa. |
| Lembrado por pessoa | PARCIAL | resources/js/ticket-details.js:9-51; details-memory.js | Lembra no `localStorage` do **navegador**, não por usuário da conta (outra pessoa no mesmo navegador herda; mesma pessoa em outro navegador não). Por pessoa de verdade exigiria salvar no servidor (função nova). |
| 1. Contato: avatar 72, nome, telefone, "cliente desde" | NÃO EXISTE | components/ticket-details.blade.php; V/../contacts/contact-card-compact.blade.php:47-67 | O bloco "Contato" hoje é lista (Nome, Empresa, Cargo, Telefone só no Histórico, E-mail) sem avatar grande, e **não há "cliente desde"** em lugar nenhum de `resources/views`. Telefone já está no cabeçalho. Falta saber se "cliente desde" = `contacts.created_at` (dado existe; texto não). |
| "Editar contato" | EXISTE | contact-card.blade.php:73-75 | Rodapé fixo do painel ("Editar contato" e "Conversar"). |
| "Histórico" (link para o contato) | PARCIAL | contact-card-compact.blade.php:41-43 (`x-history-link`, só com `$hasMore`) | Existe como link no fim de "Atendimentos anteriores", só aparece quando há mais atendimentos que os listados. Não é botão ao lado de Editar contato. |
| 2. Etiquetas da conversa: chips com × e "+ Etiqueta" abrindo seletor | EXISTE | V/ticket-tags.blade.php:7-17; components/tag-chip.blade.php, tag-picker.blade.php | Chip com × (`removeTag`) e seletor "Adicionar…". Remoção mostra toast com Desfazer. Testes: `TicketTagsTest`, `ContactCardTagsTest`. |
| 4. Etiquetas do contato | EXISTE | contacts/tags.blade.php (via contact-card-compact.blade.php:8) | Mesmo bloco "Etiquetas", linha "Contato". Ordem hoje: conversa e contato juntos; doc separa em itens 2 e 4 (ordem de seções muda; `TicketDetailsBlocksTest` verifica os blocos). |
| 3. Ticket: protocolo, setor, responsável, canal, aberto em | PARCIAL | ticket-details.blade.php:21-55 | Hoje: protocolo mono + "aberto dd/mm hh:mm", "Encerrado em", "Motivo", "Resumo do atendimento" e o aviso de SLA. Setor, responsável e canal **não estão no painel** (ficam nos chips do cabeçalho da conversa). Teste: `tests/Feature/Livewire/TicketDetailsBlocksTest.php` (`details-ticket`). |
| 5. Atendimentos anteriores: protocolo, data, motivo, quem atendeu, link para a transcrição | PARCIAL | contact-card-compact.blade.php:20-44; app/Livewire/Contacts/ContactCard.php (`$links`) | Lista protocolo, data, setor (só dos meus), selo de estado e motivo de encerramento; o card leva ao ticket (no Inbox se é meu, senão no Histórico). **Falta "quem atendeu"**. Teste: `ContactCardCompactTest.php`. |
| Blocos do código que o doc não lista | PARCIAL | contact-card-compact.blade.php:12-18, 47-67; ticket-details.blade.php:57-70 | "Observações (N)", bloco "Contato" completo, "Atualizar do Google" (modal), e "Linha do tempo" (só no Histórico). Todos recolhíveis (`x-disclosure remember`, memória no navegador). |
| Folha no celular com Transferir/Encerrar em botões de 48 px | NÃO EXISTE | ticket-details.blade.php:17 | Hoje a folha (`sheet`) só tem "Voltar à conversa"; Transferir/Encerrar ficam no cabeçalho. Mover ações para a folha é função nova (e conflita com a regra de painel inline). Fora do meu recorte (celular), citado por contexto. |

## 8. Avatar e Selo de status

| Item | Situação | Onde | Observação |
|---|---|---|---|
| Avatar 24, 36, 40, 48, 72; iniciais com cor estável (12 tons de etiqueta) | PARCIAL | resources/views/components/avatar.blade.php:1-42; V/queue-avatar.blade.php | Iniciais sempre em `bg-accent-soft`/`text-ink-2` (ou accent): **uma cor só**, não derivada do nome. Tamanhos são os do Flux (`xs..xl`). |
| Selo de canal 16 px com anel `surface` no canto | PARCIAL | V/queue-card.blade.php:48-50 | Existe só no card da Fila (`card-channel-icon`); o avatar do cabeçalho e dos detalhes não têm. Teste: `InboxChannelBadgeTest.php`. |
| Ponto `ok` 10 px (equipe online) | NÃO EXISTE no avatar | components/avatar.blade.php | Presença existe (`team-presence.js`) mas só vira texto " · online" e chips de quem vê a conversa. |
| Selo de status: Pendente vira "Na automação" (`bot`), Aguardando (`warn`, relógio), Em atendimento (`accent`, balões), Encerrado (`ok`, check) | MUDA COMPORTAMENTO (rótulo e tom) | app/Enums/TicketStatus.php:12-31; components/status-badge.blade.php:11-25 | Rótulo "Pendente" vira "Na automação". Tons hoje: PENDENTE `bot`, AGUARDANDO `warn`, EM_ATENDIMENTO **`ok`** (doc: `accent`), ENCERRADO **`neutral`** (doc: `ok`). Selo hoje é ponto + texto, sem ícones. Rótulo vem do enum e é usado em Fila, Histórico, Relatórios, Equipe; testes de texto "Pendente"/tom (`data-status-tone`) quebrariam: `tests/Feature/Livewire/InboxPendingTest.php`, `InboxQueueCardTest.php`, `QueueBotSectionTest.php`, `tests/Feature/Inbox/PanelAbilitiesAndCardTicketTest.php`, e telas de Histórico/Relatórios (fora do meu recorte; ver as outras partes). |


# Decisões para o dono (consolidado)

1. Barra inferior do celular (Fila, Contatos, Histórico, Mais) é função nova de navegação. Hoje o celular usa a gaveta do Flux. Implementar a barra e o "Mais"?
2. Folha do celular (alça, arrasto, 88 %) não existe. Hoje: Transferir/Encerrar são painéis inline e Nova conversa é modal central. Criar o componente folha?
3. Barra superior do celular com monograma, título, busca e sino: hoje só tem o botão da gaveta (busca e sino estão na gaveta). Mover?
4. Menu recolhido (trilho) por padrão no Inbox muda o comportamento atual (hoje abre expandido). Confirmar?
5. A escolha expandir/recolher será lembrada por pessoa: onde guardar? Coluna em `users` (vale em qualquer navegador) ou localStorage (só neste navegador, como o painel de detalhes)?
6. Título da aba com contador de não lidas (`(N) Tela · Empresa`): o que o N conta (mensagens não lidas, tickets com não lidas, ou aguardando)? Hoje não há total global. Também troca o separador "-" por "·" e "Atendimento" por "Fila".
7. `site.webmanifest` (e manifest por rota com o nome da empresa) e `theme-color` não existem: criar? Cores fixas?
8. Marca nos e-mails: o app não tem e-mail próprio (usa modelo padrão do Laravel/Fortify). Personalizar e-mails de redefinir senha e verificar e-mail?
9. Estado de erro de carregamento ("Não deu para carregar… Nada se perdeu. Tentar de novo") não existe em nenhuma tela. Criar por tela? O que dispara o erro (falha de rede Livewire, exceção)?
10. Faixa de reconexão: spec só tem `warn`; hoje também há "Sem conexão com o servidor" vermelho após 30 s. Manter o vermelho? E "Pode continuar escrevendo." só vale se o compositor realmente guarda localmente (guarda o rascunho, mas o envio falha): confirmar a frase.
11. Faixas atuais fora do spec: "SLA estourado: N · Abrir", "WhatsApp voltou: X", silenciar som 15 min/1 h e "Dispensar avisos". Manter? (testes de `BannerTest`, `DismissibleBannersTest`, `AlertBannersCompactTest` dependem.)
12. Faixa compacta de 12 px vira callout de 14 px com ícone de 20: confirma, sabendo que `AlertBannersCompactTest` (decisão antiga "spec 4a") será reescrito?
13. Faixa `bot` diz "Se você responder, assume a conversa." e hoje o aviso é "Em triagem automática...". Responder já assume um ticket PENDENTE? Se não, é regra nova.
14. Faixa `ok` de ticket encerrado ("Encerrado · motivo. Se o cliente escrever de novo, abre um ticket novo.") e variante `info`: não existem na conversa. Criar?
15. Páginas de erro com a marca do cliente exigem banco; hoje são isoladas de propósito para o 500 funcionar sem banco. Tentar a marca e cair em `app.name` quando falhar?
16. Textos dos erros 403/404/419/500/503 mudam e quebram `tests/Feature/ErrorPagesTest.php` (reescrever os asserts de texto). Aceito? Em especial: o 503 perde a distinção "Restauração do banco em andamento" × "Sistema em manutenção".
17. 419: "O que você escrevia foi guardado neste navegador" só é verdade para o compositor do Inbox (localStorage). Manter a frase mesmo assim, ou restringir?
18. 500: "Nada se perdeu." é promessa nova. Manter?
19. Skeletons: hoje só em Contatos e Histórico. O spec exige em toda tela (Fila com 6, conversa com bolhas). Aplicar em todas?
20. Estado vazio da Fila: "Ninguém esperando" (spec) × "Nenhum ticket por aqui." (hoje, `queue.blade.php:112`); e filtro sem resultado "Nada por aqui" + "Limpar filtro" × "Nada encontrado para «...»". Trocar os textos?


1. "Esqueci a senha" (NÃO EXISTE e MUDA): ligar `Features::resetPasswords` e pôr o link? Hoje o login diz que o acesso é criado pelo administrador e `LoginScreenTest.php:21,37` exigem que "Esqueci" não apareça. Exige e-mail de saída configurado.
2. "Entrar com passkey" no login (NÃO EXISTE na tela; backend pronto): incluir o botão? Vira a segunda forma de entrar.
3. Verificar e-mail com reenvio de 60 s (NÃO EXISTE): ligar `emailVerification` e fazer `User` implementar `MustVerifyEmail`? Hoje ninguém verifica e-mail e a view é código morto.
4. Requisitos de senha ao vivo (NÃO EXISTE): mostrar a lista com check em Redefinir e, se valer, em Segurança e na Instalação? Hoje só há o erro depois de enviar, e fora de produção nem há regra.
5. Erro de credencial sem apontar o campo (MUDA): remover o `aria-invalid` do e-mail no login? `LoginScreenTest.php:58` exige o campo marcado.
6. "Salvar" do Perfil só após alteração (MUDA): esconder o botão até haver mudança?
7. Meus alertas com 5 tipos × "Na tela"/"Som" (MUDA): criar chaves próprias para menção e WhatsApp desconectado e "Na tela" por tipo (hoje: 4 sons e balão global só para SLA estourado e WhatsApp caído)? Muda `AlertSettings` e o JSON salvo. O tipo "mensagem em ticket meu" some ou fica?
8. Estado da permissão do navegador nos alertas (PARCIAL; só a exibição é nova): mostrar permitida/bloqueada/não pedida? Hoje só pede e desliga se negada.
9. Densidade da Fila na página Aparência (PARCIAL): trazer o controle do menu do usuário para a página e tirar do menu ou manter nos dois? `QueueDensityTest.php:74` e `AccountMenuTest.php` assumem o menu.
10. Instalar com código em dois passos (MUDA): separar "código e Continuar" da criação do administrador (nome, e-mail, senha)? Hoje é um formulário só. O código "veio no e-mail de instalação", mas hoje vem de `SETUP_CODE` no `.env`, sem e-mail.
11. Primeiros passos 1 · Empresa com segmento na mesma tela (MUDA): fundir Empresa e Segmento (hoje o segmento aplica o modelo ao clicar, com guarda no servidor)? O segmento vira cartão de rádio aplicado só ao Continuar?
12. Prévia ao vivo do monograma na Empresa (PARCIAL): mostrar a inicial enquanto digita o nome, antes de salvar?
13. Passo 3 "Pronto" (NÃO EXISTE): criar a tela de resumo? Hoje conectar o canal já redireciona para a fila (`FirstStepsTest.php:196`). "Pular" continua?
14. "Convidar equipe" (NÃO EXISTE): levar para Configuração › Usuários ou criar um fluxo de convite? Hoje só existe criar usuário.
15. Estado "Conectado" no WhatsApp (MUDA): manter o redirecionamento automático ou parar numa tela "Conectado" antes de seguir?
16. QR de 240 px e instruções numeradas (PARCIAL): o assistente passa a ter um QR próprio, mais enxuto, em vez do cartão completo de Canais?
17. Restauração: barra "N de M" e "Não feche esta página" (NÃO EXISTE): trocar as etapas atuais pelos rótulos do doc (ex. "Restaurando mensagens")? Botão "Entrar" no fim em vez do redirecionamento automático de 2,5 s (muda `restore-progress.js:49-52` e `RestoreStatusTest.php`)? A marca do cliente não pode vir do banco nessa página.
18. Vocabulário: o app diz "chave de acesso" e o doc "passkey". Qual termo vale?


1. **Resumo de urgência (`.urg`) na Fila: NÃO EXISTE.** Hoje há só "Aguardando/Meus/Próximo a atender" na coluna da conversa vazia. Posso criar as três colunas (esperando resposta, fora do SLA, mais antigo) e também o botão "fora do SLA"? E o resumo antigo da conversa vazia continua ou é substituído?
2. **"Esperando resposta" por `waiting_since` ou por status "Aguardando"?** O doc define por `waiting_since` (inclui em atendimento sem resposta), a aba Aguardando filtra por STATUS. O botão "fora do SLA" leva a Aguardando: aceita que a aba não mostre os em atendimento fora do SLA, ou a aba muda de critério?
3. **Lista plana com divisor "Já respondidos": MUDA.** Hoje a lista é agrupada por status (Aguardando, Em atendimento). Confirmar que as seções somem e a ordem passa a ser só a da consulta.
4. **Aba Pendentes some, grupo "Na automação" vai para o TOPO: MUDA.** O que acontece com links `?tab=pendentes`? O grupo aparece em todas as abas ou só em Todos? E o rótulo do enum `TicketStatus::PENDENTE` ("Pendente") vira "Na automação" no sistema inteiro (Histórico, relatórios)?
5. **Abas com contadores em Todos e Encerrados: NÃO EXISTE.** Contar o quê em Encerrados (os 7 dias/50 exibidos ou o total)? Contador de Todos inclui os pendentes?
6. **Chips de etiquetas "mais usadas" + "Mais…": NÃO EXISTE.** Qual critério de "mais usadas" (uso em tickets abertos, em tudo, quantas chips)? Ou basta manter o seletor atual?
7. **Segmentado de ordem "sempre visível": MUDA.** Hoje some na aba Encerrados (ela ignora a ordem). Em Encerrados o segmentado fica oculto, desabilitado ou muda a ordenação do encerrado?
8. **Prévia "Você: …" quando a última mensagem é da equipe: NÃO EXISTE.** Aceita incluir a direção da última mensagem na consulta da Fila?
9. **Tempo de espera com "respondido" e estados ok/âmbar/vermelho com ícone e fundo: MUDA.** (a) Limiar do âmbar: o código usa 75 % do SLA (SlaClock::WARN_RATIO), o doc diz 80 %; qual vale? (b) O texto passa de "há 12 min." para "12 min" (muda servidor e JS juntos).
10. **Card sem cadeado "não fecha sozinho", alarme silenciado e linha do canal/número?** O doc não os cita; mantém no card, ou vão só para o cabeçalho da conversa?
11. **Responsável "Você" e estado visível no card: MUDA.** Hoje o nome sai na aba Meus e o estado vive no cabeçalho de seção. Confirmar o novo comportamento (estado em cada card, "Você" sempre).
12. **Modo compacto sem linha 3: MUDA.** Compacto passa a esconder também etiquetas, setor e responsável (hoje só esconde a prévia).
13. **Estados novos da Fila (carregando com 6 skeletons, erro, "Limpar filtro"): NÃO EXISTEM.** Quer o carregando mesmo sem a Fila carregar assíncrona hoje? Qual a falha que o "erro" cobre?
14. **Densidade e busca fora do menu: MUDA.** Densidade passa do menu do usuário para o cabeçalho da Fila (e também fica em Minha conta > Aparência): fica nos dois lugares? A busca vira campo sempre visível (a lupa e o fechar-limpa deixam de existir)?
15. **Celular: barra inferior (4 destinos) e FAB "Nova conversa": NÃO EXISTEM** (hoje gaveta + botão no cabeçalho). Substitui a gaveta?
16. **Folhas no celular (Transferir, Encerrar, Nova conversa): MUDA.** Hoje Transferir/Encerrar são painéis inline e Nova conversa é modal; o detalhe é tela cheia abaixo de `2xl`. Confirmar o padrão de folha (arrasto, véu) e que Transferir/Encerrar migram para dentro dos detalhes.
17. **"Voltar do sistema fecha a folha antes de sair da conversa": NÃO EXISTE.** O ticket aberto não está na URL/histórico. Aceita o ticket aberto (e a folha) entrarem no histórico do navegador?


Só NÃO EXISTE e MUDA COMPORTAMENTO (as dúvidas de PARCIAL que mexem em regra entram junto).

1. **Responder em ticket na automação assume a conversa** (faixa "Se você responder, assume a conversa."): hoje o ticket `pendente` não tem compositor nem Assumir; só dá para ler e transferir. Quer mesmo permitir responder e assumir direto da automação (mudando `TicketPolicy::claim/reply`), ou só reescrever a faixa mantendo "transfira para um setor"?
2. **Eventos de sistema na conversa** (transferiu, assumiu, encerrou): não aparecem no Inbox hoje, só na "Linha do tempo" do Histórico. Quer mostrar na conversa do Inbox (função nova, usando `TicketEvent`)?
3. **Transferir e Encerrar como modal/folha em vez de painel inline**: muda o fluxo atual (painel entre cabeçalho e conversa, `panel` travado, `inboxPanel`). Confirma a troca e a atualização dos testes de InboxRoutingTest, InboxPanelSelectsTest, InboxPendingTest, CloseWithSummaryTest e dos testes JS `inbox-panel*`?
4. **Setor em 3 cartões**: o código lista todos os setores que recebem (quantidade variável). Os cartões valem para qualquer número de setores, ou o doc assume exatamente 3?
5. **Selo "Ausente" na transferência**: hoje só existe "online" (texto). Ausente exigiria definir o que é (sem presença? inativo por N minutos?). Defina a regra ou mantenha só Online/sem selo.
6. **Toast "Transferido para Setor · Pessoa"**: hoje a transferência com sucesso é silenciosa. Confirma toast novo?
7. **Botão Encerrar desabilitado sem motivo**: hoje habilitado, com erro do servidor. Confirma só desabilitar na tela (regra no servidor fica)?
8. **Encerrar visível sempre?** O doc mostra Assumir, Transferir e Encerrar para "sem responsável", mas a política só deixa Encerrar para o responsável ou supervisor/admin, e Transferir para quem tem a permissão. Mantém as permissões atuais (botões somem por papel) ou o doc é a regra?
9. **"Cliente desde" no painel e avatar de 72**: não existe hoje. Usar a data de criação do contato? Confirma incluir?
10. **Painel de detalhes "lembrado por pessoa"**: hoje é por navegador (`localStorage`). Quer por usuário no servidor (campo novo) ou o navegador basta?
11. **Ticket no painel com setor, responsável e canal**: hoje só no cabeçalho. Confirma repetir no painel?
12. **Atendimentos anteriores com "quem atendeu"**: o card hoje não mostra o responsável. Confirma incluir (dado existe em `assigned_user_id`/evento de encerramento; escolher qual)?
13. **Botão "Histórico" no painel**: hoje só um link condicional ("Ver todos") dentro de Atendimentos anteriores. Confirma botão fixo ao lado de Editar contato?
14. **Nota interna vira "Nota privada"** e **"Enviada pelo celular" vira "Pelo celular da empresa"**, **"Reenviar" vira "Tentar de novo"**: troca de texto que quebra testes (InboxNotesTranscriptTest, BubbleColorsTest, TicketTimelineTest, InboxTest, OutboxResendTest). Confirma os textos novos? E a confirmação "pode já ter sido enviada" fica?
15. **Rótulo "Pendente" vira "Na automação" e tons do selo** (Em atendimento `accent`, Encerrado `ok`): vale em todas as telas que usam `TicketStatus::label()/tone()`. Confirma a mudança global?
16. **Gravação de áudio em um passo** ("Enviar áudio" direto, com onda): hoje há prévia/regravar. Confirma o fluxo novo ou mantém gravar, ouvir, enviar?
17. **Botão Mencionar (`at-symbol`) e dica "Enter envia · Shift+Enter"**: não existem como controle/texto (o "@" e o Enter já funcionam). Confirma incluir?
18. **Vídeo com play desenhado e duração**, **documento com número de páginas**: hoje player nativo e sem páginas. Confirma (páginas exigiria ler o PDF)?
19. **Campo "Canal" em Nova conversa**: o doc não o cita, mas o código exige escolher o canal. Mantém?
20. **Extras do código que o doc não desenha** (Tomar, menu "Mais ações" com "Não fecha sozinho" e "Silenciar alarme", cadeado, colegas vendo, Observações, Atualizar do Google, estado Fila/⏳ de envio, "Antes:" das edições, menus da bolha): continuam como estão ou o redesenho os remove?

Não verificado: medidas reais em pixels e comportamento visual no celular (só leitura de código); tokens `bubble-out`, `talk`, `quote`, `read` já existem em `resources/css/app.css:27-38`, mas `warn-line`, `bot-soft`, `danger-soft` (usados pelo doc) não foram todos conferidos; se o encerramento manual avisa o cliente (CloseTicket) não foi lido.


---

# Parte B: Contatos, Histórico, Equipe, Relatórios, Auditoria, Automação e Configuração

# Inventário B: 03-telas.md × código (Contatos, Histórico, Equipe, Relatórios, Auditoria, Automação, Configuração)

Legenda: EXISTE (só visual) | PARCIAL | NÃO EXISTE (função nova) | MUDA COMPORTAMENTO. Caminhos relativos a C:\Projetos\chatbot. Linhas aproximadas, conferidas nos arquivos citados.

## Contatos
| Item | Situação | Onde | Observação |
|---|---|---|---|
| Tabela Flux com avatar+nome, telefone, etiquetas, ações | EXISTE | resources/views/livewire/contacts/index.blade.php (flux:table, `contacts-table`) | Já é flux:table em cartão. No celular a linha já mostra telefone sob o nome (não vira card de fato). |
| Coluna "último atendimento" | NÃO EXISTE | contacts/index.blade.php; app/Livewire/Contacts/Index.php (query só `with('tags')`) | A lista não traz data do último ticket. O dado existe (tickets.opened_at/closed_at), mas a coluna e a consulta são novas. |
| Busca | EXISTE | Index.php `$search` (#[Url q]), `Contact::search` | Busca por nome, telefone, e-mail ou empresa. |
| Filtro por etiqueta | EXISTE | Index.php `$tagId`; x-tag-picker | Só etiquetas de escopo contato. |
| "Novo contato" primário | EXISTE | index.blade.php (botão + form `showNew`); Index::createContact | Formulário inline hoje; sem mudança de função. |
| "Importar do Google" no menu "Mais" | NÃO EXISTE | só há "Atualizar do Google" por contato (ContactCard::previewGoogle, PullContactFromGoogle) | A sincronização é de ida (docs: settings/google-contacts "só de ida"). Não há importação em massa. |
| Menu "Mais" na barra da lista | NÃO EXISTE | — | Só existe como contêiner; sem outra ação para pôr nele. |
| Painel lateral de 480 px (desktop) / tela cheia (celular) | EXISTE (só visual) | index.blade.php: flux:modal flyout, `max-w-md` (448 px), `contact-drawer` | Já é gaveta; largura 448→480 e tela cheia no celular são ajuste. |
| Dados editáveis, etiquetas, "Iniciar conversa" | EXISTE | contacts/contact-card-full.blade.php, contact-card.blade.php (form), chat-button.blade.php | "Editar contato" troca para formulário (modo leitura/edição). |
| Atendimentos como linha do tempo | PARCIAL | contact-card-full.blade.php (lista "Atendimentos anteriores" com x-link-card) | Existe como lista de cartões, sem visual de linha do tempo; limitada, com "Ver todos" para o Histórico. |
| Estado vazio com "Novo contato" e "Conectar Google Contatos" | PARCIAL | index.blade.php (@empty: x-empty-state "Nenhum contato encontrado.") | Vazio existe, sem as duas ações. "Conectar Google" leva a configuracoes.google (admin only): supervisor/atendente não poderiam usar. Decisão. |

## Histórico
| Item | Situação | Onde | Observação |
|---|---|---|---|
| Filtros em uma linha que quebra | MUDA COMPORTAMENTO (layout) | resources/views/livewire/history/index.blade.php (busca + popover "Filtros" com Aplicar/Limpar) | Hoje os filtros ficam num popover com Aplicar. Linha visível é mudança de fluxo. |
| Período com presets Hoje/7/30/Personalizado | PARCIAL | History\Index `$from`/`$to` (datas); `DEFAULT_DAYS` | Só duas datas; sem presets (Reports/Audit têm presets hoje/7/30). |
| Filtro por setor, atendente, motivo | EXISTE | Index.php `sectorId`, `userId`, `outcome` | Motivo = close_reason. |
| Filtro por etiqueta | NÃO EXISTE | — (Index.php sem tagId; HistoryResults não filtra por tag) | Função nova na consulta e na UI. |
| Busca por protocolo ou contato | EXISTE | `$q`; placeholder "Contato, protocolo ou texto" | Busca também texto das mensagens (HistorySearchTest). |
| Lista como tabela (protocolo mono, contato, setor, atendente, motivo, duração, encerrado em) | PARCIAL | history/index.blade.php (lista de botões com avatar) | Tem todos os dados exceto duração na linha (duração só no cabeçalho do ticket). Hoje é lista mestre-detalhe, não tabela. |
| Transcrição em painel lateral de 640 px ou página `transcript-page` | MUDA COMPORTAMENTO | history/index.blade.php: 3 colunas (lista, conversa, x-ticket-details); `inbox/transcript-page.blade.php` é a página de mensagens do Inbox, não rota | Hoje a conversa fica numa coluna fixa ao lado da lista (ticketId na URL). O doc pede painel sobreposto. Nome `transcript-page` no doc aponta para um componente Livewire interno (TranscriptPage), não uma tela. |
| Bolhas iguais às da conversa, só leitura | EXISTE | `@include('livewire.inbox.transcript', readonly=true)` | Mesmo componente do Inbox. |
| Topo com resumo do atendimento e motivo | PARCIAL | history/index.blade.php faixa "Encerrado em… por… · duração N min" + selo do motivo; x-ticket-details | Existe; "resumo" (close_summary) aparece nos detalhes. |
Testes que provavelmente quebram se virar tabela/painel: tests/Feature/History/HistoryPageTest.php, HistoryFiltersTest.php, HistoryPaginationTest.php, HistoryLiveTest.php, HistoryTimelineTest.php, HistoryContactFilterTest.php; tests/Feature/Livewire/AccessibleNamesTest.php, MorphKeysTest.php, ChildKeysTest.php.

## Equipe
| Item | Situação | Onde | Observação |
|---|---|---|---|
| Cartões "Online agora" | PARCIAL | resources/js/team-presence.js; team/index.blade.php (`teamMember` Alpine, online por presença) | Online existe por pessoa; não há contagem agregada. |
| Cartão "Em atendimento" | PARCIAL | Team\Index `serving_count` por pessoa | Total = soma, nova na tela. |
| Cartão "Fila sem responsável" | PARCIAL | `openTickets` (aguardando/em atendimento); Inbox já conta | Contagem não existe nesta tela. |
| Cartão "SLA cumprido hoje %" | PARCIAL | AttendanceReport (Reports) calcula SLA % do período | Existe em Relatórios; "hoje" existe como período (`hoje`). Novo aqui. |
| Tabela por pessoa: avatar com ponto online | PARCIAL | team/index.blade.php (ponto `bg-ok` + "online/offline") | Lista, não flux:table; avatar ausente. |
| Setor | NÃO EXISTE na tela | users têm setores (sector_user) | Dado existe; só falta exibir. |
| Estado Online / Ausente / Offline | NÃO EXISTE (Ausente) | team-presence.js, GoOfflineJob | Só online/offline. "Ausente" exige regra nova de inatividade. |
| Carga "3 de 5" com barra | NÃO EXISTE (o "de 5") | só `serving_count` | Não há limite de atendimentos por pessoa (nenhuma coluna/config de capacidade). Decisão do dono: criar capacidade? |
| SLA cumprido no período por pessoa | NÃO EXISTE | AttendanceReport by_agent tem só assumidos, mediana de 1ª resposta e encerrados | SLA% por atendente não é calculado. |
| Tempo médio de 1ª resposta por pessoa | PARCIAL | by_agent `median_seconds` (mediana, não média; em Relatórios) | Existe como mediana. |
Testes: tests/Feature/Team/TeamPageTest.php (só checa acesso, membros ativos e openTickets: sobrevive se `members`/`openTickets` forem mantidos).

## Relatórios
| Item | Situação | Onde | Observação |
|---|---|---|---|
| Filtro de período fixo ao rolar | PARCIAL | reports/index.blade.php (radio.group segmented: Hoje/7/30; `$period` URL) | Já é segmentado; "fixo ao rolar" é visual. |
| Filtros de setor e atendente | NÃO EXISTE | Reports\Index só tem `period` | AttendanceReport não aceita setor/atendente. |
| Indicador: atendimentos | EXISTE | x-stat "Tickets abertos" (`opened`) | Rótulo diferente. |
| Indicador: tempo médio de 1ª resposta | MUDA COMPORTAMENTO | x-stat "1ª resposta mediana (horário de expediente)" | Código usa mediana em horário de expediente; doc diz "médio". Decidir qual vale. |
| Indicador: SLA cumprido | EXISTE | x-stat `sla_percent` | Com meta (`$target`). |
| Indicador: tempo médio de atendimento | NÃO EXISTE | — | Não há duração média de atendimento em AttendanceReport. O 4º cartão de hoje é "Sem resposta além do SLA" (some ou vira outro bloco?). |
| Variação vs período anterior com seta e texto | PARCIAL | Reports\Index::notes()/change() ("+12% vs 7 dias anteriores") | Texto com sinal existe; seta (ícone) não, e só em 3 dos cartões. |
| Gráfico de barras por setor (cor segue o setor) | PARCIAL | components/bar-chart.blade.php (barra `fill-accent`) | Setores não têm cor (Sector: name, menu_order, status). Cor por setor = função nova (ver Configuração › Setores). |
| Tendência diária (linha 2 px, crosshair, tooltip) | PARCIAL | components/trend-chart.blade.php (polilinha 2 px, pontos) | Mostra "SLA cumprido por dia", não atendimentos/dia. Sem crosshair; dica por `title`. |
| Por atendente (barras horizontais, rótulo direto) | EXISTE | components/agent-chart.blade.php; tabela por atendente | |
| Mapa de calor dia × hora com legenda | EXISTE | components/heatmap.blade.php | Legenda existe (confirmar texto "pouco → muito"). Tokens `chart-*`/`heat-*` não conferidos. |
| Título descritivo, tooltip e "Ver como tabela" | PARCIAL | cada gráfico tem `<div class="sr-only"><table>` | Tabela alternativa só para leitor de tela; botão visível "Ver como tabela" é novo. |
Testes: tests/Feature/Reports/AttendanceReportTest.php, ReportsMarkupTest.php, HeatmapTest.php, TrendChartTest.php, AgentChartTest.php; tests/Feature/Components/StatTest.php, BarChartTest.php (rótulos, estrutura).

## Auditoria
| Item | Situação | Onde | Observação |
|---|---|---|---|
| Abas "Trilha de ações" / "Log do sistema" | MUDA COMPORTAMENTO | components/audit-tabs.blade.php (links "Tickets" e "Sistema", só para admin) | Hoje são duas rotas (auditoria, auditoria.sistema), `<nav>` com aria-current, não `role=tablist`. Nomes e o conteúdo mudam (ver linhas abaixo). Supervisor vê só Tickets. |
| Trilha: quando, quem, ação (verbo por extenso), alvo, detalhes que expandem | PARCIAL | audit/index.blade.php (TicketEvent: Data e hora, Usuário, Ação em selo, Ticket, Detalhe); TicketEventText::label | A "Trilha" de hoje é só de eventos de ticket. Ação aparece como rótulo, não verbo no passado. Detalhe não expande (texto direto). |
| Trilha: filtros pessoa, ação, período | EXISTE | Audit\Index `userId`, `type`, `period` | |
| Log do sistema: nível (Info/Aviso/Erro), mensagem, contexto mono que expande | NÃO EXISTE | audit/system-log.blade.php lista audit_logs (AuditLog): data, ação, "O que aconteceu", IP; filtros período/usuário/grupo | Hoje é uma auditoria de ações administrativas (login, backup, usuário...), sem nível nem contexto JSON. Log técnico com nível não existe. Decidir: renomear o atual (Sistema) ou criar log com nível? |
Testes: tests/Feature/Livewire/AuditPageTest.php, tests/Feature/Audit/SystemLogPageTest.php, SystemLogBadgeTest.php, TicketsAuditBadgeTest.php, tests/Feature/ErrorPagesTest.php (referenciam as abas/rotas).

## Automação
| Item | Situação | Onde | Observação |
|---|---|---|---|
| Lista de fluxos em cartões | PARCIAL | automation/index.blade.php (lista `<li>` em x-panel) | Tem nome, blocos, última edição, ativação por canal, versões, duplicar, apagar. |
| Gatilho em texto ("Toda conversa nova no WhatsApp Vendas") | PARCIAL | ativação por canal (`channels.workflow_id`) | O gatilho é o canal ativo; texto não é montado. |
| Estado Ativo / Rascunho / Com erro | MUDA COMPORTAMENTO | selo "Publicado · versão N" / "Nunca publicado"; "Ativo em <canal>" por botão | Ativo hoje é por canal; "Rascunho" ≈ nunca publicado; "Com erro" não existe (sem estado persistido). |
| Última edição | EXISTE | `updated_at` ("rascunho editado d/m H:i") | |
| Conversas hoje | NÃO EXISTE | BotSession existe (app/Models/BotSession.php) | Sem contagem por workflow/dia. Consulta nova. |
| "Nova automação" abre modelos (rótulo hoje "Novo workflow") | EXISTE (texto) | index.blade.php botão "Novo workflow" + painel "Começar de" (WorkflowTemplates) | Troca de rótulo e vocabulário (também "Workflows" no título/subtítulo). Testes por texto: tests/Feature/Livewire/AutomationIndexTest.php, tests/Feature/Layout/NavigationTest.php. |
| Canvas com grade de pontos | EXISTE (só visual) | resources/css/app.css `.flow-canvas` (l.191-203) | Conferir se já é pontilhado. |
| Blocos: cabeçalho com ícone por categoria, resumo, saídas com rótulo | PARCIAL | resources/js/flow-editor/editor.js (template do nó), nodes.js | Existe o bloco com saídas; ícone por categoria e resumo no corpo a conferir. |
| Estado selecionado (borda accent e anel) | EXISTE | app.css `.flow-node.is-selected` l.232 | |
| Estado inválido (borda danger, ícone de alerta; lista no painel) | PARCIAL | app.css `.is-invalid` l.233; lista de erros em faixa acima do canvas (editor.blade.php l.34) | Lista fica numa faixa, não no painel; sem ícone no cabeçalho. |
| Em execução (teste), anel pulsante | PARCIAL | app.css `.flow-node.is-active` l.234 (borda ok + anel) | Sem pulso/animação nem reduced-motion. |
| Conexões 2 px line-strong; selecionada accent | PARCIAL | editor.js (Rete) | Estilo a ajustar. |
| Painel de propriedades de 360 px | EXISTE (só visual) | editor.blade.php l.173 `w-72` (288 px) | |
| Minimapa ≥ 1100 px canto inferior esquerdo | EXISTE | editor.js l.184 (rete-minimap), app.css l.264-266 | Conferir posição. |
| Barra superior: nome, estado, Testar, Salvar, Publicar | PARCIAL | editor.blade.php l.20-23: "Salvar rascunho", "Testar", "Publicar" | Rótulo "Salvar rascunho"→"Salvar"; estado do fluxo não aparece. Teste: tests/Feature/Livewire/AutomationEditorTest.php, AutomationEditorSaveTest.php, AutomationSimulatorTest.php. |
| Celular só leitura com faixa "Para editar, use um computador" | NÃO EXISTE | nenhuma ocorrência no código | Hoje o editor é editável em qualquer largura. É mudança de regra (bloqueia edição no celular). |
| (Fora do doc) Desfazer/Refazer, paleta lateral, menu de contexto, duplicar, versões | EXISTE | editor.blade.php | O doc não cita; manter. |

## Configuração
### Padrão `settings-page` e submenu
| Item | Situação | Onde | Observação |
|---|---|---|---|
| Padrão único `settings-page` | PARCIAL | components/settings-page.blade.php (usado por 11 telas); Holidays e AutoClose são sub-painéis embutidos | Já é um padrão. "Dois padrões" de hoje: settings-page e as páginas de conta (resources/views/pages/settings/layout.blade.php, Navigation::accountGroups). |
| Conteúdo em 720 px | MUDA COMPORTAMENTO (layout) | settings-page: `max-w-4xl` (896); `width="wide"` e `split` (até 7xl, 2 colunas em 2xl) | Horário e SLA, Sistema e Backup usam 2 colunas; passam a 1 coluna de 720. |
| Título, frase e seções em cartões | EXISTE | x-page-header + x-panel | |
| Salvar por seção | PARCIAL | cada x-panel tem o seu form em Horário/SLA/Empresa; Users/Setores salvam por linha | Ver páginas individuais. |
| Submenu grupos | MUDA COMPORTAMENTO | app/Support/Navigation.php l.37-53 | Hoje: Atendimento (Setores, Horário e SLA, Encerramento, Respostas rápidas, Etiquetas), Equipe (Usuários), Conexões (Canais, Google Contatos), Empresa (Empresa e assinatura, Anexos e retenção, Backup do banco, Sistema). Doc: "Canais e integrações", "Empresa e sistema", e "Feriados" e "Encerramento automático" como itens próprios. Hoje Feriados é painel dentro de Horário e SLA e Encerramento automático é painel dentro de Encerramento (junto com Motivos de encerramento, que o doc não lista). Testes: tests/Feature/Layout/NavigationTest.php, SidebarTest.php, tests/Feature/Livewire/AutoClosePageTest.php. |
| Motivos de encerramento (lista, ordem, exige resumo, ativo) | EXISTE e SEM LUGAR NO DOC | settings/closing.blade.php | Função existente que o doc não menciona: decidir onde fica no submenu. |

### Telas
| Tela | Situação | Onde | Observação |
|---|---|---|---|
| Setores: lista com cor/ícone, pessoas e SLA por setor | PARCIAL | settings/sectors.blade.php (nome, ordem, estado Ativo/Fora do menu/Desativado, apagar) | Cor/ícone: NÃO EXISTE (Sector tem name, menu_order, status). Pessoas por setor: existe (sector_user), falta exibir. SLA por setor: NÃO EXISTE. |
| Setores: excluir diz para onde vão os tickets abertos | PARCIAL | sectors.blade.php `data-confirm="Apagar o setor X? Os tic…"`; Sector::hasOpenTickets | Já confirma e bloqueia com tickets abertos; "para onde vão" a conferir (hoje a regra parece ser bloquear). Pode MUDAR COMPORTAMENTO se os tickets passarem a ser movidos. |
| Horário: grade dia × abre/fecha, "Fechado" por interruptor | PARCIAL | business-hours-page.blade.php (várias faixas por dia; "Fechado" = dia sem faixa; botão "Faixa") | Sem interruptor; várias faixas/dia (almoço) é função existente que a grade simples do doc não cobre. |
| SLA de 1ª resposta por setor em minutos | NÃO EXISTE | Hoje um único prazo global (`slaMinutes`) e meta % (`slaTargetPercent`) em business-hours-page; tickets.sla_* | SLA por setor muda o cálculo (CheckSlaCommand, AttendanceReport, alertas). |
| Prévia "âmbar a partir de 12 min, vermelho depois de 15" | NÃO EXISTE | — | Limiar 80% existe no cálculo do alerta; prévia é nova. |
| Feriados: lista por ano, nacional/municipal/personalizado, importar nacionais, adicionar | PARCIAL | settings/holidays.blade.php, HolidayKind (nacional, estadual, municipal, facultativo, manual) | Existe lista com tipo, cadastro manual, chave "a empresa fecha" e importar por JSON (arquivo). "Importar nacionais" sem arquivo: NÃO EXISTE. Agrupar por ano a conferir. |
| Encerramento automático: interruptor, N horas, mensagem, motivo usado, prévia em bolha | PARCIAL | settings/auto-close.blade.php (interruptor, horas e minutos, só horário de atendimento, aviso antes, despedida) | "Motivo usado": NÃO EXISTE configurável (não há campo de motivo em AutoClose). Prévia em bolha NÃO EXISTE. Aviso prévio e "só horário de atendimento" existem e o doc não cita. |
| Respostas rápidas: tabela com atalho mono, texto, setor; painel lateral com contador e prévia | PARCIAL | settings/quick-replies.blade.php (lista em x-panel; shortcut, body, sector_id) | Contador e prévia em bolha: NÃO EXISTE. Painel lateral em vez de formulário: visual. |
| Etiquetas: chip, escopo, uso, nome e paleta de 12 tons, prévia nos dois formatos | PARCIAL | settings/tags.blade.php; withCount tickets/contacts; enum TagColor | Escopo e uso existem. Paleta tem 11 cores (azul…pedra), não 12: NÃO EXISTE a 12ª. Prévia dos dois formatos a conferir. |
| Usuários: papel, setores, estado, último acesso | PARCIAL | settings/users.blade.php (papel, e-mail, setores, tickets abertos, Inativo, Editar, Desativar/Reativar) | Último acesso: NÃO EXISTE (sem coluna em users; só audit_logs auth.login). Papéis existem (UserRole admin/supervisor/atendente). "Novo usuário" e "Desativar" já existem. |
| Canais: cartão por número, Conectado/Desconectado/Aguardando QR, sessão mono, Reconectar mostra QR, Desconectar confirma | EXISTE (só visual) | settings/channel-card.blade.php (selo de estado, QR no cartão, "Sessão" mono, menu "Mais", confirmações) | Já tem mais (renomear, desativar, excluir sessão, importar histórico, QR/pareamento por código). |
| Google Contatos: estado, conta, última sincronização, conectar/reconectar/desconectar | PARCIAL | settings/google-contacts.blade.php (conta, status, enviados/pendentes/erro, auto-criar) | "Última sincronização" não é exibida (só "Conectado em"). |
| Empresa: nome, logo (soltar, recorte, prévia no menu e login), segmento, assinatura com interruptor e prévia | PARCIAL | settings/company.blade.php (nome fantasia, logotipo com avatar-uploader/cropper, assinatura ligada/modelo/posição, contato de acesso) | Segmento: NÃO EXISTE (sem campo). Prévia em bolha da assinatura existe a conferir; "Assinar com o nome de quem enviou" é por usuário hoje (users.sign_messages) e o modelo da empresa é outro: confirmar a semântica. |
| Anexos e retenção: limites e prazo, consequência por extenso | PARCIAL | settings/retention.blade.php (prazo fixo `PurgeMediaCommand::RETENTION_DAYS`, uso, expurgo 03:30, "Executar expurgo agora") | Prazo e limites não são editáveis (constante). A frase por extenso é texto novo. Se o doc quer prazo editável, é função nova. |
| Backup: criar agora (primário), lista data/tamanho/Baixar, Restaurar em cartão separado, confirmação com perda | PARCIAL | settings/backups.blade.php (Fazer backup agora, Backups guardados, Baixar, Restaurar, conferência com palavra de confirmação, upload de .dump, bancos guardados, voltar ao banco guardado) | Existem as ações. Confirmação hoje exige digitar palavra (`$confirm !== $confirmWord`) e lista consequências; o texto "Tudo o que foi feito depois de 09/12, 03:00 se perde" é novo. Se o diálogo virar x-confirm-dialog simples, MUDA o fluxo (testes em tests/Feature/Backup, tests/Feature/Restore). |
| Sistema: versão mono, "última versão"/"Versão X disponível" com notas e Atualizar, restart-overlay | EXISTE | settings/system.blade.php; components/restart-overlay.blade.php | Existe tudo; atualização exige digitar palavra de confirmação. Tela tem ainda token Coolify e "Zerar sistema" (não citados no doc). |

## Decisões para o dono
NÃO EXISTE (função nova):
1. Contatos: coluna "último atendimento" na lista.
2. Contatos: "Importar do Google" em massa (hoje só "Atualizar do Google" por contato; sync é só de ida) e menu "Mais".
3. Contatos: estado vazio com "Conectar Google Contatos" (rota é só admin).
4. Histórico: filtro por etiqueta e presets de período (Hoje/7/30/Personalizado).
5. Equipe: estado "Ausente"; carga "N de M" (não existe limite por pessoa); SLA cumprido por pessoa; cartões de totais (Fila sem responsável, SLA hoje).
6. Relatórios: filtros de setor e atendente; indicador "tempo médio de atendimento"; gráfico por setor com cor do setor; botão visível "Ver como tabela".
7. Auditoria: Log do sistema com nível (Info/Aviso/Erro) e contexto expansível (hoje é auditoria de ações de admin, sem nível).
8. Automação: "conversas hoje" por fluxo; estado "Com erro"; faixa e modo só leitura no celular.
9. Setores: cor/ícone, SLA por setor (hoje SLA é um valor global) e prévia "âmbar a partir de X, vermelho depois de Y".
10. Feriados: "Importar nacionais" sem arquivo.
11. Encerramento automático: campo "motivo usado" e prévia em bolha.
12. Respostas rápidas: contador de caracteres e prévia em bolha.
13. Etiquetas: 12ª cor (hoje 11).
14. Usuários: coluna "último acesso".
15. Google Contatos: "última sincronização".
16. Empresa: campo "segmento".
17. Anexos e retenção: prazo/limites editáveis (hoje prazo é constante), se o doc quer isso.

MUDA COMPORTAMENTO:
1. Histórico: filtros em linha visível (sai o popover com Aplicar) e transcrição em painel de 640 px em vez da coluna fixa de hoje.
2. Relatórios: "médio" (doc) vs "mediana em horário de expediente" (código) no tempo de 1ª resposta; destino do 4º cartão "Sem resposta além do SLA".
3. Auditoria: abas Tickets/Sistema (duas rotas, Sistema só admin) viram "Trilha de ações"/"Log do sistema"; nomes e conteúdo mudam.
4. Automação: estado do fluxo Ativo/Rascunho/Com erro (hoje Ativo é por canal); "Novo workflow" vira "Nova automação" (e "Workflows" no título).
5. Configuração: largura 720 px (some o layout em 2 colunas de Horário, Sistema, Backup); submenu muda de grupos e separa Feriados e Encerramento automático; falta lugar para "Motivos de encerramento".
6. Setores: excluir "diz para onde vão os tickets" (hoje bloqueia com tickets abertos): se passar a mover tickets, é regra nova.
7. Backup e Sistema: confirmação por palavra digitada (hoje) vs diálogo com texto de perda (doc).
8. Horário: grade com interruptor "Fechado" não comporta várias faixas por dia (almoço), que existem hoje.
9. Empresa: "Assinar com o nome de quem enviou" é por usuário hoje (users.sign_messages) e a assinatura da empresa é outra coisa: confirmar qual fica.

