<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Convenções de UI que não podem voltar para trás (selo único, botões só do Flux). */
class ViewConventionsTest extends TestCase
{
    /** @return array<string, string> caminho relativo → conteúdo, de todas as views Blade */
    private function views(): array
    {
        $root = dirname(__DIR__, 2).'/resources/views';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        $out = [];

        foreach ($files as $file) {
            if (str_ends_with($file->getFilename(), '.blade.php')) {
                $out[str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1))] = (string) file_get_contents($file->getPathname());
            }
        }

        return $out;
    }

    /** A tela da conversa é só o esqueleto: cabeçalho, painéis, compositor e resumo vivem em `partials/` (cada um com seu @include). */
    public function test_tela_da_conversa_e_o_esqueleto_das_partes(): void
    {
        $inbox = $this->views()['livewire/inbox/inbox.blade.php'];

        $this->assertLessThan(200, substr_count($inbox, "\n") + 1, 'inbox.blade.php tem menos de 200 linhas');

        foreach (['header', 'transfer', 'close', 'composer', 'summary'] as $parte) {
            $this->assertStringContainsString("@include('livewire.inbox.partials.{$parte}')", $inbox);
            $this->assertArrayHasKey("livewire/inbox/partials/{$parte}.blade.php", $this->views());
        }
    }

    /** O layout `inbox` empilha a faixa de alertas e a tela: a tela ocupa o que sobra (`flex-1`), nunca `h-dvh` inteiro, senão estoura a viewport. */
    public function test_historico_ocupa_o_espaco_que_sobra_como_o_inbox(): void
    {
        $historico = $this->views()['livewire/history/index.blade.php'];

        $this->assertDoesNotMatchRegularExpression('/^<div\s+class="[^"]*h-dvh/m', $historico);
        $this->assertMatchesRegularExpression('/^<div\s+class="grid min-h-0 flex-1 /m', $historico);
    }

    /** `sr-only` numa `<table>` não se esconde: a tabela ignora a altura de 1 px e, fora do fluxo perto do fim da página, estica o documento e solta a barra lateral sticky. Envolva a tabela numa `<div class="sr-only">`. */
    public function test_sr_only_nunca_vai_direto_numa_tabela(): void
    {
        foreach ($this->views() as $path => $html) {
            preg_match_all('/<table\b[^>]*\bclass="[^"]*\bsr-only\b[^"]*"/', $html, $tabelas);

            $this->assertSame([], $tabelas[0], "{$path}: sr-only direto numa <table> estica a página e solta a barra lateral sticky; envolva a tabela numa <div class=\"sr-only\">");
        }
    }

    public function test_views_nao_usam_mais_status_color_nem_selo_a_mao(): void
    {
        // Contadores numéricos (não são estado): o selo de SLA da sidebar e o contador do sino.
        $contadores = ['layouts/app/sidebar.blade.php', 'livewire/alerts/bell.blade.php'];

        foreach ($this->views() as $path => $html) {
            $this->assertStringNotContainsString('$statusColor', $html, "{$path}: o tom vem do enum (tone()), não de closure local");
            $this->assertDoesNotMatchRegularExpression('/<flux:badge[^>]*\s:?color=/', $html, "{$path}: flux:badge com cor da paleta; use <x-status-badge>");

            if ($path === 'components/status-badge.blade.php' || in_array($path, $contadores, true)) {
                continue;
            }

            foreach (explode("\n", $html) as $n => $line) {
                $this->assertDoesNotMatchRegularExpression('/rounded-full[^"\']*\spx-[^"\']*(bg|text)-(ok|warn|danger|bot)\b|(bg|text)-(ok|warn|danger|bot)\b[^"\']*\srounded-full[^"\']*\spx-/', $line, $path.':'.($n + 1).': pílula de estado feita à mão; use <x-status-badge>');
            }
        }
    }

    /**
     * Piso de legibilidade: nenhum texto abaixo de 12 px (`text-xs`) nas views nem nas classes montadas em JS. Pega `text-[10px]`,
     * `text-[8.5px]` e `text-[0.6875rem]`; texto de 10 e 11 px não se lê em tela comum nem de celular.
     */
    public function test_nenhum_texto_abaixo_de_12px(): void
    {
        $small = '/text-\[(?:(?:[0-9]|1[01])(?:\.\d+)?px|0?\.(?:[0-6]\d*|7[0-4]\d*)rem)\]/';

        // A própria guarda: o que ela deve e o que não deve pegar.
        foreach (['text-[10px]', 'text-[11px]', 'text-[8.5px]', 'text-[9px]', 'text-[0.6875rem]'] as $bad) {
            $this->assertSame(1, preg_match($small, $bad), $bad);
        }
        foreach (['text-[12px]', 'text-[13px]', 'text-[0.75rem]', 'text-xs', 'text-[var(--tag-fg)]'] as $good) {
            $this->assertSame(0, preg_match($small, $good), $good);
        }

        foreach ($this->views() as $path => $html) {
            $this->assertDoesNotMatchRegularExpression($small, $html, "{$path}: texto abaixo de 12 px (use text-xs)");
        }

        foreach (glob(dirname(__DIR__, 2).'/resources/js/*.js') ?: [] as $file) {
            $this->assertDoesNotMatchRegularExpression($small, (string) file_get_contents($file), basename($file).': texto abaixo de 12 px');
        }
    }

    /**
     * Piso de toque: link de protocolo sublinhado e os controles pequenos conhecidos têm alvo de ao menos 24 px (WCAG 2.2, 2.5.8).
     * É uma guarda de convenção: vê o padrão `underline-offset-2` do app (link novo sublinhado de outro jeito não entra); o script de
     * auditoria `docs/superpowers/audit/ux-audit.js` mede todos os alvos no navegador.
     */
    public function test_alvos_de_clique_pequenos_tem_ao_menos_24px(): void
    {
        $min24 = '/(?<![\w-])min-h-6!?(?![\w-])/';

        // A própria guarda: `min-h-60` e `min-h-64` não valem como 24 px.
        $this->assertSame(1, preg_match($min24, 'inline-flex min-h-6 items-center'));
        $this->assertSame(0, preg_match($min24, 'inline-flex min-h-60 items-center'));
        $this->assertSame(0, preg_match($min24, 'min-h-64'));

        foreach ($this->views() as $path => $html) {
            preg_match_all('/class="([^"]*underline-offset-2[^"]*)"/', $html, $links);

            foreach ($links[1] as $class) {
                $this->assertMatchesRegularExpression($min24, $class, "{$path}: link sublinhado precisa de min-h-6 (alvo de 24 px)");
            }
        }

        $views = $this->views();
        $css = (string) preg_replace('/\s+/', ' ', (string) file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css'));
        foreach (['.bubble-menu', '.float-btn'] as $seletor) {
            $this->assertMatchesRegularExpression('/(?:^|[ }{])'.preg_quote($seletor, '/').' \{[^}]*min-width: 1\.5rem;[^}]*min-height: 1\.5rem/', $css, $seletor.' (alvo de 24 px)');
        }
        $this->assertMatchesRegularExpression('/\.float-btn--react \{[^}]*width: 1\.5rem;[^}]*height: 1\.5rem/', $css, 'reação flutuante');
        $this->assertMatchesRegularExpression('/min-h-6[^\n]*aria-label="Renomear|aria-label="Renomear[^\n]*min-h-6/', $views['livewire/settings/sectors.blade.php'], 'botão Renomear');
        $this->assertMatchesRegularExpression('/id="alert-volume"[^\n]*class="[^"]*(?<![\w-])h-6(?![\w-])/', $views['pages/settings/⚡alerts.blade.php'], 'controle de volume');
    }

    public function test_nenhuma_view_usa_texto_de_13px(): void
    {
        foreach ($this->views() as $path => $html) {
            $this->assertStringNotContainsString('text-[13px]', $html, "{$path}: use text-sm (título) ou text-xs (secundário), não 13 px");
        }
    }

    public function test_protocolo_do_cabecalho_e_checkboxes_do_editor_tem_alvo_de_24px(): void
    {
        $views = $this->views();

        $this->assertMatchesRegularExpression('/<span tabindex="0" class="[^"]*(?<![\w-])min-h-6(?![\w-])/', $views['components/conversation-header-line.blade.php'], 'protocolo do cabeçalho');

        $editor = $views['livewire/automation/editor.blade.php'];
        $caixas = preg_match_all('/<input type="checkbox"/', $editor);
        $this->assertGreaterThan(0, $caixas);
        $this->assertSame($caixas, preg_match_all('/<(?:label|span)[^>]*class="[^"]*(?<![\w-])min-h-6(?![\w-])[^"]*"[^>]*>\s*<input type="checkbox"/', $editor), 'checkbox do editor dentro de rótulo/contêiner de 24 px');
    }

    /** Só `flux:button`: o `x-ui.button` próprio foi migrado e removido (regra em docs/ui-botoes.md). */
    public function test_nenhuma_view_usa_wire_confirm(): void
    {
        foreach ($this->views() as $path => $html) {
            $this->assertStringNotContainsString('wire:confirm', $html, "{$path}: use data-confirm (diálogo do app, resources/js/confirm-dialog.js), não o confirm() do navegador");
        }
    }

    public function test_todo_data_confirm_tem_rotulo_e_tom_conhecidos(): void
    {
        foreach ($this->views() as $path => $html) {
            $confirms = substr_count($html, 'data-confirm="');

            $this->assertSame($confirms, substr_count($html, 'data-confirm-label="'), "{$path}: todo data-confirm precisa de data-confirm-label");
            $this->assertSame($confirms, preg_match_all('/data-confirm-tone="(?:danger|primary)"/', $html), "{$path}: todo data-confirm precisa de data-confirm-tone danger|primary");
        }
    }

    public function test_nenhuma_view_usa_x_ui_button(): void
    {
        foreach ($this->views() as $path => $html) {
            $this->assertStringNotContainsString('<x-ui.button', $html, "{$path}: use <flux:button> (docs/ui-botoes.md)");
        }

        $this->assertFileDoesNotExist(dirname(__DIR__, 2).'/resources/views/components/ui/button.blade.php');
    }

    /**
     * Os `<button>` crus que sobram são gatilhos internos, não ações. Mudar esta lista é uma decisão (docs/ui-botoes.md), não um acaso.
     *
     * @return array<string, int> arquivo => quantidade de `<button` aprovada
     */
    private function botoesCrusAprovados(): array
    {
        return [
            'components/bottom-bar/item.blade.php' => 1, // o "Mais" da barra inferior do celular: gatilho da folha, com ícone sobre o rótulo (o flux:button não desenha assim)
            'components/link-card.blade.php' => 1, // cartão inteiro clicável que abre o ticket (o flux:button não desenha cartão)
            'components/tag-picker.blade.php' => 1, // opção da lista selecionável do seletor de etiquetas
            'flux/navlist/group.blade.php' => 1, // sobrescrita do Flux
            'livewire/alerts/bell.blade.php' => 2, // gatilho do sino e item de alerta (lista selecionável)
            'livewire/automation/editor.blade.php' => 3, // foco no erro (Validar e Testar) e paleta de blocos (lista)
            'livewire/contacts/index.blade.php' => 1, // linha da lista de contatos
            'livewire/history/index.blade.php' => 1, // linha da lista do Histórico
            'livewire/inbox/audio-player.blade.php' => 2, // controles do player
            'livewire/inbox/media.blade.php' => 4, // abrir a foto e o PDF e fechar as prévias (sobre fundo escuro)
            'livewire/inbox/new-conversation.blade.php' => 1, // item da lista de contatos
            'livewire/inbox/partials/composer.blade.php' => 4, // abas Responder/Nota (2), itens da lista de respostas rápidas do botão, Salvar nota (colorido do modo nota)
            'livewire/inbox/partials/header.blade.php' => 1, // o nome do cabeçalho abre os detalhes no celular (alvo de toque sobre o título; o menu ⋮ tem o mesmo caminho)
            'livewire/inbox/queue-card.blade.php' => 1, // cartão da fila (o card inteiro abre o ticket)
            'livewire/inbox/queue.blade.php' => 1, // "fora do SLA" do resumo de urgência (a coluna inteira é o botão)
            'livewire/inbox/timeline.blade.php' => 6, // botão mínimo da bolha, citação, Reenviar e edição (o laço da conversa, extraído do transcript)
            'livewire/inbox/transcript.blade.php' => 9, // itens do menu e emojis (peso do HTML por bolha, decisão do dono 06/12)
            'livewire/settings/channel-card.blade.php' => 2, // seletor QR / código de pareamento
            'pages/settings/⚡two-factor-setup-modal.blade.php' => 1, // copiar dentro do campo
        ];
    }

    /**
     * Altura dos botões por contexto (docs/ui-botoes.md): `sm` (32 px) em toda tela do app, `xs` em linha densa e faixa. Sem `size`
     * (40 px) só nas telas de entrada, de instalação e de erro, e no compositor da conversa (acompanha o campo de texto).
     */
    public function test_botao_de_40px_so_onde_a_regra_permite(): void
    {
        $permitidos = ['pages/auth/', 'livewire/setup/', 'errors/', 'restore/', 'components/passkey-verify.blade.php'];
        $fora = [];

        foreach ($this->views() as $path => $html) {
            if (str_starts_with($path, 'vendor/') || array_filter($permitidos, fn (string $p): bool => str_starts_with($path, $p)) !== []) {
                continue;
            }

            array_push($fora, ...$this->botoesSemSize($path, $html));
        }

        $this->assertSame([], $fora, 'botão sem size (40 px) fora das telas de entrada, instalação e erro');
    }

    /**
     * Botões sem `size` (40 px) de uma view. Na inbox só o compositor (ícones e Enviar, que acompanham o campo de texto) e o cartão
     * "Próximo a atender" (altura própria) são isentos, por elemento e não pelo arquivo inteiro.
     *
     * @return list<string>
     */
    private function botoesSemSize(string $path, string $html): array
    {
        $isentos = match ($path) {
            'livewire/inbox/partials/composer.blade.php' => '/aria-label="(Emoji|Anexar arquivo|Respostas rápidas|Mais ações do compositor|Gravar áudio|Enviar)"/u',
            'livewire/inbox/partials/summary.blade.php' => '/data-testid="summary-nearest"/',
            default => null,
        };
        $fora = [];

        preg_match_all('/<flux:button(?![.\w-])((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>/s', $html, $tags);

        foreach ($tags[1] as $attrs) {
            if (preg_match('/(^|\s):?size=/', $attrs) || ($isentos !== null && preg_match($isentos, $attrs))) {
                continue;
            }

            $fora[] = $path.': '.trim(mb_substr((string) preg_replace('/\s+/', ' ', $attrs), 0, 80));
        }

        return $fora;
    }

    public function test_botao_de_40px_novo_na_inbox_seria_pego(): void
    {
        $composer = 'livewire/inbox/partials/composer.blade.php';
        $summary = 'livewire/inbox/partials/summary.blade.php';

        $this->assertSame([], $this->botoesSemSize($composer, '<flux:button aria-label="Enviar" icon="paper-airplane" />'));
        $this->assertSame([], $this->botoesSemSize($summary, '<flux:button data-testid="summary-nearest" variant="filled">x</flux:button>'));
        $this->assertCount(1, $this->botoesSemSize($summary, '<flux:button aria-label="Enviar" icon="paper-airplane" />'));

        foreach (['livewire/inbox/inbox.blade.php', 'livewire/inbox/partials/header.blade.php', $composer, $summary] as $path) {
            $this->assertCount(1, $this->botoesSemSize($path, '<flux:button variant="subtle" icon="star" aria-label="Favoritar" />'), $path);
        }
    }

    public function test_botoes_crus_restantes_sao_os_aprovados(): void
    {
        $atual = [];

        foreach ($this->views() as $path => $html) {
            $n = substr_count($html, '<button');

            if ($n > 0) {
                $atual[$path] = $n;
            }
        }

        ksort($atual);
        $aprovado = $this->botoesCrusAprovados();
        ksort($aprovado);

        $this->assertSame($aprovado, $atual, 'botão de ação é <flux:button>; <button> cru só para gatilho interno aprovado (docs/ui-botoes.md)');
    }

    /** Mono só em código (DESIGN.md, "The Mono Is Code Rule", papel `typography.code`): cada view com `font-mono` está aqui com o motivo. */
    public function test_font_mono_so_nas_views_aprovadas(): void
    {
        $allowed = [
            'components/conversation-header-line.blade.php' => 'protocolo na linha do cabeçalho da conversa',
            'components/ticket-details.blade.php' => 'protocolo na linha do Ticket',
            'components/link-card.blade.php' => 'título do cartão é o protocolo',
            'errors/layout.blade.php' => 'código do erro ("Erro 404") em mono, como a especificação',
            'layouts/app/sidebar.blade.php' => 'atalho "Ctrl K"',
            'livewire/audit/index.blade.php' => 'protocolo do chamado',
            'livewire/audit/system-log.blade.php' => 'IP',
            'livewire/automation/editor.blade.php' => 'chaves e ids do editor',
            'livewire/history/index.blade.php' => 'protocolo da coluna da tabela do Histórico',
            'livewire/inbox/partials/summary.blade.php' => 'protocolo',
            'livewire/inbox/queue-card.blade.php' => 'protocolo do cartão de Encerrados',
            'livewire/inbox/note.blade.php' => 'rótulo de autor em caixa-alta na bolha',
            'livewire/inbox/timeline.blade.php' => 'rótulos de autor/estado em caixa-alta na bolha e "Antes:"',
            'livewire/settings/backups.blade.php' => 'nome de arquivo e de banco, versões, compressão',
            'livewire/settings/channel-card.blade.php' => 'engine, sessão e código de pareamento',
            'livewire/settings/channels.blade.php' => 'URL do webhook, evento e sessão',
            'livewire/settings/company.blade.php' => 'botão "Monoespaçado" da assinatura',
            'livewire/settings/system.blade.php' => 'versão e variáveis de ambiente',
            'livewire/setup/first-steps.blade.php' => 'nome da sessão do WAHA',
            'livewire/setup/install.blade.php' => 'código de instalação colado pelo dono',
            'livewire/setup/partials/channel-qr.blade.php' => 'nome da sessão do WAHA',
            'pages/settings/two-factor/⚡recovery-codes.blade.php' => 'códigos de recuperação do 2FA',
        ];

        foreach ($this->views() as $path => $html) {
            if ($path === 'welcome.blade.php' || ! str_contains($html, 'font-mono')) {
                continue;
            }

            $this->assertArrayHasKey($path, $allowed, "{$path}: font-mono só para código; número e data usam tabular-nums");
        }
    }

    public function test_hora_contadores_e_valores_sao_inter_com_tabular_nums(): void
    {
        $views = $this->views();
        $classes = [
            'message-time' => $this->classeDoClass($views['livewire/inbox/message-time.blade.php'], 'data-testid="message-time"'),
            'card-unread' => $this->classeDe($views['components/unread-badge.blade.php'], 'data-testid="card-unread"'),
            'aba aguardando' => $this->classeDe($views['livewire/inbox/queue.blade.php'], 'data-testid="tab-count-aguardando"'),
            'aba meus' => $this->classeDe($views['livewire/inbox/queue.blade.php'], 'data-testid="tab-count-meus"'),
            'x-stat' => $this->classeDe($views['components/stat.blade.php'], 'data-stat-value'),
        ];

        foreach ($classes as $nome => $trecho) {
            $this->assertStringNotContainsString('font-mono', $trecho, $nome);
            $this->assertStringContainsString('tabular-nums', $trecho, $nome);
        }
    }

    /** Como `classeDe`, para elemento cujas classes vêm de `@class([...])`. */
    private function classeDoClass(string $html, string $ancora): string
    {
        $this->assertSame(1, preg_match('/'.preg_quote($ancora, '/').'.*?@class\(\[(.*?)\]\)>/s', $html, $m), $ancora);

        return $m[1];
    }

    private function classeDe(string $html, string $ancora): string
    {
        $this->assertSame(1, preg_match('/'.preg_quote($ancora, '/').'.*?class="([^"]*)"|class="([^"]*)"[^>]*?'.preg_quote($ancora, '/').'/', $html, $m), $ancora);

        return $m[1] !== '' ? $m[1] : $m[2];
    }
}
