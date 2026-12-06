<?php

namespace Tests\Unit;

use App\Enums\TagColor;
use PHPUnit\Framework\TestCase;

class ThemeTokensTest extends TestCase
{
    private const TOKENS = ['ink', 'ink-2', 'ink-3', 'line', 'canvas', 'surface', 'muted', 'accent', 'accent-content', 'accent-foreground', 'accent-soft', 'warn', 'danger', 'ok', 'bot', 'read', 'bubble-out', 'talk', 'quote', 'danger-foreground', 'warn-foreground'];

    public function test_todo_token_tem_algum_uso(): void
    {
        $root = dirname(__DIR__, 2);
        $sources = '';

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/resources/views', \FilesystemIterator::SKIP_DOTS)) as $file) {
            $sources .= (string) file_get_contents($file->getPathname());
        }

        $css = (string) file_get_contents($root.'/resources/css/app.css');
        $unused = array_values(array_filter(self::TOKENS, function (string $token) use ($sources, $css): bool {
            $usage = '/(?:bg|text|border|ring|fill|stroke|from|to|via|outline|divide|placeholder|decoration|shadow|accent|caret)-'.preg_quote($token, '/').'(?![a-z0-9-])/';
            $used = preg_match($usage, $sources) === 1 || preg_match($usage, $css) === 1 || str_contains($css, 'var(--color-'.$token.')') || str_contains($sources, 'var(--color-'.$token.')');

            return ! $used;
        }));

        $this->assertSame([], $unused, 'token definido e nunca usado: remova do CSS e da lista');
    }

    public function test_corpo_ativa_as_variantes_cv05_e_cv08_da_inter(): void
    {
        $css = $this->css();

        $this->assertMatchesRegularExpression('/body\s*\{[^}]*font-feature-settings:\s*"cv05",\s*"cv08";/', $css);
        $this->assertMatchesRegularExpression('/\.font-mono,\s*code,\s*kbd,\s*samp,\s*pre\s*\{[^}]*font-feature-settings:\s*normal;/', $css);
    }

    private function css(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css');
    }

    /** @return array<string, string> token → hex */
    private function hexes(string $block): array
    {
        preg_match_all('/--color-([a-z0-9-]+):\s*(#[0-9a-fA-F]{6})\s*;/', $block, $m, PREG_SET_ORDER);

        return array_column($m, 2, 1);
    }

    /** @return array{light: array<string, string>, dark: array<string, string>} */
    private function themes(): array
    {
        $css = $this->css();
        preg_match('/\.dark\s*\{([^}]*)\}/', $css, $dark);
        $light = $this->hexes((string) preg_replace('/\.dark\s*\{[^}]*\}/', '', $css));

        return ['light' => $light, 'dark' => [...$light, ...$this->hexes($dark[1] ?? '')]];
    }

    private function luminance(string $hex): float
    {
        $channels = array_map(function (string $c): float {
            $v = hexdec($c) / 255;

            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    private function ratio(string $a, string $b): float
    {
        [$hi, $lo] = [max($this->luminance($a), $this->luminance($b)), min($this->luminance($a), $this->luminance($b))];

        return ($hi + 0.05) / ($lo + 0.05);
    }

    public function test_cada_token_semantico_tem_valor_no_claro_e_no_escuro(): void
    {
        preg_match('/\.dark\s*\{([^}]*)\}/', $this->css(), $dark);
        $light = $this->themes()['light'];
        $overrides = $this->hexes($dark[1] ?? '');

        foreach (self::TOKENS as $token) {
            $this->assertArrayHasKey($token, $light, "claro: {$token}");
            $this->assertArrayHasKey($token, $overrides, "escuro: {$token}");
        }
    }

    public function test_a_marca_e_neutra_e_o_aviso_e_ambar(): void
    {
        $themes = $this->themes();

        $this->assertSame('#27272a', $themes['light']['accent'] ?? null);
        $this->assertSame('#27272a', $themes['light']['accent-content'] ?? null);
        $this->assertSame('#ffffff', $themes['light']['accent-foreground'] ?? null);
        $this->assertSame('#ffffff', $themes['dark']['accent'] ?? null);
        $this->assertSame('#ffffff', $themes['dark']['accent-content'] ?? null);
        $this->assertSame('#27272a', $themes['dark']['accent-foreground'] ?? null);
        $this->assertSame('#92400e', $themes['light']['warn'] ?? null);
        $this->assertSame('#fbbf24', $themes['dark']['warn'] ?? null);
        $this->assertStringNotContainsString('#facc15', strtolower($this->css()));
        $this->assertStringNotContainsString('#12705a', strtolower($this->css()));
    }

    /** Texto, fundo e linhas são da mesma família (zinc, a do Flux): sem o verde da marca antiga nem o stone quente. */
    public function test_os_neutros_sao_todos_zinc_nos_dois_temas(): void
    {
        $themes = $this->themes();
        $zinc = [
            'light' => ['ink' => '#18181b', 'ink-2' => '#52525b', 'ink-3' => '#71717a', 'line' => '#e4e4e7', 'canvas' => '#fafafa', 'surface' => '#ffffff', 'accent-soft' => '#e4e4e7'],
            'dark' => ['ink' => '#fafafa', 'ink-2' => '#d4d4d8', 'ink-3' => '#a1a1aa', 'line' => '#3f3f46', 'canvas' => '#18181b', 'surface' => '#27272a', 'accent-soft' => '#3f3f46'],
        ];

        foreach ($zinc as $theme => $tokens) {
            foreach ($tokens as $token => $hex) {
                $this->assertSame($hex, $themes[$theme][$token] ?? null, "{$theme}: {$token}");
            }
        }
    }

    /** Aviso e nota interna têm fundo amarelo próprio (`warn-soft`): texto, rótulo e cadeado legíveis sobre ele e contorno visível. */
    public function test_aviso_e_nota_tem_fundo_amarelo_proprio_e_texto_legivel_nos_dois_temas(): void
    {
        foreach ($this->themes() as $theme => $t) {
            $this->assertArrayHasKey('warn-soft', $t, "{$theme}: warn-soft");
            $this->assertArrayHasKey('warn-line', $t, "{$theme}: warn-line");

            foreach (['ink', 'ink-2', 'warn'] as $text) {
                $this->assertGreaterThanOrEqual(4.5, $this->ratio($t[$text], $t['warn-soft']), "{$theme}: {$text} sobre warn-soft");
            }

            $this->assertGreaterThanOrEqual(1.3, $this->ratio($t['warn-line'], $t['warn-soft']), "{$theme}: warn-line sobre warn-soft");
        }
    }

    public function test_bolha_da_equipe_tem_token_proprio_e_texto_legivel(): void
    {
        $themes = $this->themes();
        $this->assertSame('#e4e4e7', $themes['light']['bubble-out'] ?? null);
        $this->assertSame('#52525b', $themes['dark']['bubble-out'] ?? null);

        foreach ($themes as $theme => $t) {
            $this->assertGreaterThanOrEqual(4.5, $this->ratio($t['ink'], $t['bubble-out']), "{$theme}: ink sobre bubble-out");
        }
    }

    /** A cauda da primeira bolha do grupo é o `::before` da bolha, na cor dela (`--bubble-bg`), com 8 x 13 px. */
    public function test_cauda_da_bolha_e_um_pseudo_elemento_de_8_por_13_na_cor_da_bolha(): void
    {
        $css = file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css');

        $this->assertSame(1, preg_match('/\.bubble--tail::before \{([^}]*)\}/', $css, $m), '.bubble--tail::before ausente');
        $this->assertStringContainsString('width: 8px', $m[1]);
        $this->assertStringContainsString('height: 13px', $m[1]);
        $this->assertStringContainsString('background: var(--bubble-bg)', $m[1]);
    }

    /** O único link com cor própria dentro da bolha é o "Conversar" do contato (`text-accent-content`); os demais herdam `ink`, coberto acima. Teste de caracterização. */
    public function test_link_dentro_da_bolha_da_equipe_tem_contraste(): void
    {
        foreach ($this->themes() as $theme => $t) {
            $this->assertGreaterThanOrEqual(4.5, $this->ratio($t['accent-content'], $t['bubble-out']), "{$theme}: accent-content sobre bubble-out");
        }
    }

    public function test_hora_do_card_selecionado_passa_sobre_muted(): void
    {
        foreach ($this->themes() as $theme => $t) {
            $this->assertGreaterThanOrEqual(4.5, $this->ratio($t['ink-2'], $t['muted']), "{$theme}: ink-2 sobre muted");
        }
    }

    /** Os fundos tingidos das bolhas (nossa, bot, aviso) onde o texto secundário e o tique de lido aparecem. */
    private function bubbleGrounds(array $t): array
    {
        return ['accent-soft' => $t['accent-soft'], 'bot/15' => $this->mix($t['bot'], $t['surface'], 0.15), 'bubble-out' => $t['bubble-out'], 'warn-soft' => $t['warn-soft'], 'surface' => $t['surface'], 'canvas' => $t['canvas']];
    }

    /** `ink-3` não chega sobre bolha tingida (3,8:1): o texto secundário dentro delas usa `ink-2`, que passa em todos os fundos. */
    public function test_texto_secundario_da_bolha_usa_ink_2_e_passa_em_todos_os_fundos_tingidos(): void
    {
        foreach ($this->themes() as $theme => $t) {
            foreach ($this->bubbleGrounds($t) as $ground => $hex) {
                $this->assertGreaterThanOrEqual(4.5, $this->ratio($t['ink-2'], $hex), "{$theme}: ink-2 sobre {$ground}");
            }
        }
    }

    /** O tique "Lida" (azul, como no WhatsApp) é o token `read`, legível em todos os fundos de bolha nos dois temas. */
    public function test_tique_de_lida_tem_token_proprio_com_contraste_nos_fundos_de_bolha(): void
    {
        foreach ($this->themes() as $theme => $t) {
            $this->assertArrayHasKey('read', $t, "{$theme}: read");

            foreach ($this->bubbleGrounds($t) as $ground => $hex) {
                $this->assertGreaterThanOrEqual(4.5, $this->ratio($t['read'], $hex), "{$theme}: read sobre {$ground}");
            }
        }
    }

    /** O microfone "não ouvido" é ícone (não texto): pede 3:1 e o `ink-3` dá ao menos isso sobre os fundos de bolha nos dois temas. */
    public function test_microfone_ink_3_tem_contraste_de_icone_nas_bolhas(): void
    {
        foreach ($this->themes() as $theme => $t) {
            foreach (['bubble-out' => $t['bubble-out'], 'surface' => $t['surface']] as $ground => $hex) {
                $this->assertGreaterThanOrEqual(3.0, $this->ratio($t['ink-3'], $hex), "{$theme}: ink-3 sobre {$ground}");
            }
        }
    }

    /**
     * Dentro das bolhas tudo está sobre fundo tingido: nada de `text-ink-3` nas views do conteúdo delas. Só o `audio-player` tem
     * uma ocorrência: o bind do ícone decorativo do microfone "não ouvido" (o texto equivalente vai em `sr-only`).
     */
    public function test_conteudo_das_bolhas_nao_usa_ink_3(): void
    {
        $root = dirname(__DIR__, 2).'/resources/views/livewire/inbox/';
        $offenders = [];

        foreach (['media', 'location', 'contact', 'quote-preview', 'audio-player', 'message-time'] as $view) {
            // Exceção única: o bind do microfone "não ouvido" (ícone decorativo, ver o teste de contraste logo abaixo).
            $source = str_replace("heard ? 'text-read' : 'text-ink-3'", '', (string) file_get_contents($root.$view.'.blade.php'));

            if (str_contains($source, 'text-ink-3')) {
                $offenders[] = $view;
            }
        }

        if (str_contains((string) file_get_contents($root.'transcript.blade.php'), 'border-line pl-2 text-xs text-ink-3')) {
            $offenders[] = 'transcript (histórico de edição)';
        }

        $this->assertSame([], $offenders);
    }

    /** O fundo da conversa (`talk`): claro `muted`, escuro igual ao `canvas`; o texto secundário passa sobre ele. */
    public function test_texto_secundario_passa_sobre_o_fundo_da_conversa(): void
    {
        $themes = $this->themes();

        foreach ($themes as $theme => $t) {
            $this->assertGreaterThanOrEqual(4.5, $this->ratio($t['ink-2'], $t['talk']), "{$theme}: ink-2 sobre talk");
        }

        $this->assertSame($themes['dark']['canvas'], $themes['dark']['talk']);
    }

    /** O filete do separador de dia (`ink-3` a 40 % nos dois temas) fica acima do `line` antigo e do piso de cada tema. */
    public function test_filete_do_separador_de_dia_e_mais_forte_que_o_line_antigo_nos_dois_temas(): void
    {
        foreach (['light' => 1.5, 'dark' => 1.9] as $theme => $piso) {
            $t = $this->themes()[$theme];
            $ratio = $this->ratio($this->mix($t['ink-3'], $t['talk'], 0.4), $t['talk']);

            $this->assertGreaterThanOrEqual($piso, $ratio, "{$theme}: filete sobre talk");
            $this->assertGreaterThan($this->ratio($t['line'], $t['talk']), $ratio, "{$theme}: mais forte que o line antigo");
        }
    }

    /** O nome da citação (`quote`) e o texto secundário passam sobre a caixa da citação (preto a 6 % no claro, 22 % no escuro). */
    public function test_nome_da_citacao_tem_contraste_sobre_a_caixa_da_citacao(): void
    {
        foreach ($this->themes() as $theme => $t) {
            $alpha = $theme === 'light' ? 0.06 : 0.22;

            foreach (['surface', 'bubble-out'] as $ground) {
                $box = $this->mix('#000000', $t[$ground], $alpha);

                $this->assertGreaterThanOrEqual(4.5, $this->ratio($t['quote'], $box), "{$theme}: quote sobre a caixa em {$ground}");
                $this->assertGreaterThanOrEqual(4.5, $this->ratio($t['ink-2'], $box), "{$theme}: ink-2 sobre a caixa em {$ground}");
            }
        }
    }

    /** Aviso de apagada e separador de dia ficam direto sobre o fundo da conversa: `ink-2`, nunca `ink-3`. */
    public function test_aviso_de_apagada_e_separador_de_dia_nao_usam_ink_3(): void
    {
        $lines = file(dirname(__DIR__, 2).'/resources/views/livewire/inbox/transcript.blade.php') ?: [];
        $checked = 0;

        foreach ($lines as $line) {
            if (str_contains($line, 'data-testid="revoked-notice"') || str_contains($line, 'data-testid="day-separator"')) {
                $checked++;
                $this->assertStringNotContainsString('text-ink-3', $line);
            }
        }

        $this->assertSame(2, $checked);
    }

    /** O âmbar de aviso a 10% sobre claro vira um salmão rosado: o fundo de aviso e de nota é o token `warn-soft`. */
    public function test_nenhuma_view_pinta_aviso_com_warn_translucido(): void
    {
        $offenders = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2).'/resources/views')) as $file) {
            if (! str_ends_with((string) $file, '.blade.php')) {
                continue;
            }

            foreach (file((string) $file) ?: [] as $n => $line) {
                if (preg_match('/(?:bg|border)-warn\/(?:10|20|30)/', $line, $m) === 1) {
                    $offenders[] = basename((string) $file).':'.($n + 1).' '.$m[0];
                }
            }
        }

        $this->assertSame([], $offenders, 'use bg-warn-soft e border-warn-line');
    }

    /** O minimapa do editor (rete) traz o retângulo de visão em amarelo fixo, dentro do shadow DOM: ele fica em tons de cinza. */
    public function test_minimapa_do_editor_nao_traz_o_amarelo_padrao_da_biblioteca(): void
    {
        $this->assertMatchesRegularExpression('/rete-minimap\s*\{[^}]*filter:\s*grayscale\(1\)/', $this->css());
    }

    public function test_bloco_do_editor_tem_cabecalho_neutro_e_a_categoria_so_no_icone(): void
    {
        preg_match('/\.flow-head\s*\{([^}]*)\}/', $this->css(), $head);

        $this->assertStringContainsString('background: var(--color-canvas)', $head[1] ?? '');
        $this->assertStringNotContainsString('--flow-cat', $head[1] ?? '');
        $this->assertMatchesRegularExpression('/\.flow-head svg\s*\{[^}]*color:\s*var\(--flow-cat\)/', $this->css());
    }

    public function test_icone_de_cada_categoria_tem_contraste_sobre_o_canvas_nos_dois_temas(): void
    {
        preg_match('/^\.flow-canvas\s*\{([^}]*)\}/m', $this->css(), $light);
        preg_match('/\.dark \.flow-canvas\s*\{([^}]*)\}/', $this->css(), $dark);

        foreach (['light' => $light[1] ?? '', 'dark' => $dark[1] ?? ''] as $theme => $block) {
            preg_match_all('/--flow-cat-([a-z]+):\s*(#[0-9a-fA-F]{6})/', $block, $m, PREG_SET_ORDER);
            $this->assertCount(6, $m, $theme);

            foreach ($m as [, $cat, $hex]) {
                $this->assertGreaterThanOrEqual(3.0, $this->ratio($hex, $this->themes()[$theme]['canvas']), "{$theme}: {$cat}");
            }
        }
    }

    public function test_o_flux_enxerga_o_zinc_de_verdade_sem_remapear_para_stone(): void
    {
        $this->assertDoesNotMatchRegularExpression('/--color-zinc-\d+:\s*var\(--color-stone/', $this->css());
    }

    public function test_contraste_minimo_de_texto_nos_dois_temas(): void
    {
        foreach ($this->themes() as $theme => $t) {
            foreach (['canvas', 'surface'] as $ground) {
                foreach (['ink', 'ink-2', 'ink-3', 'accent-content', 'warn', 'danger', 'ok', 'bot'] as $text) {
                    $this->assertGreaterThanOrEqual(4.5, $this->ratio($t[$text], $t[$ground]), "{$theme}: {$text} sobre {$ground}");
                }
            }
            $this->assertGreaterThanOrEqual(4.5, $this->ratio($t['accent-foreground'], $t['accent']), "{$theme}: accent-foreground sobre accent");
        }
    }

    public function test_movimento_reduzido_zera_transicoes(): void
    {
        $this->assertStringContainsString('@media (prefers-reduced-motion: reduce)', $this->css());
        $this->assertStringContainsString('--duration-base: 200ms', $this->css());
    }

    public function test_cada_fundo_de_token_tem_texto_proprio_com_contraste(): void
    {
        foreach ($this->themes() as $theme => $t) {
            foreach (['accent', 'danger', 'warn'] as $ground) {
                $this->assertGreaterThanOrEqual(4.5, $this->ratio($t[$ground.'-foreground'], $t[$ground]), "{$theme}: {$ground}-foreground sobre {$ground}");
            }
        }
    }

    public function test_aviso_e_erro_legiveis_sobre_o_proprio_tom_de_fundo(): void
    {
        foreach ($this->themes() as $theme => $t) {
            foreach (['canvas', 'surface'] as $ground) {
                foreach (['warn', 'danger', 'ok', 'bot'] as $tone) {
                    foreach ($tone === 'warn' ? [0.10, 0.20] : ($tone === 'bot' ? [0.10, 0.15] : [0.10]) as $alpha) { // warn/20 é o realce da aba "Nota privada"; bot/15 é a bolha do bot
                        $tint = $this->mix($t[$tone], $t[$ground], $alpha);
                        $this->assertGreaterThanOrEqual(4.5, $this->ratio($t[$tone], $tint), "{$theme}: {$tone} sobre {$tone}/".(int) ($alpha * 100)." em {$ground}");
                    }
                }
            }
        }
    }

    public function test_nenhuma_view_usa_texto_branco_fixo_sobre_fundo_de_token(): void
    {
        $offenders = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2).'/resources/views')) as $file) {
            if (! str_ends_with((string) $file, '.blade.php')) {
                continue;
            }
            foreach (file((string) $file) ?: [] as $n => $line) {
                if (preg_match('/bg-(?:accent|ink|danger|warn|ok|bot)(?![\w\/-])/', $line) && str_contains($line, 'text-white')) {
                    $offenders[] = basename((string) $file).':'.($n + 1);
                }
            }
        }

        $this->assertSame([], $offenders, 'use text-<token>-foreground no lugar de text-white');
    }

    /** Mistura `$top` sobre `$bottom` com a opacidade dada (a classe `bg-x/10` do Tailwind). */
    /** Os dois tons do selo que não são `/10` de um token: `accent` (`accent-content` sobre `accent-soft`) e `neutral` (`ink-2` sobre canvas/surface). */
    public function test_selo_accent_e_neutral_tem_contraste_aa_nos_dois_temas(): void
    {
        foreach ($this->themes() as $theme => $t) {
            $this->assertGreaterThanOrEqual(4.5, $this->ratio($t['accent-content'], $t['accent-soft']), "{$theme}: accent-content sobre accent-soft");

            foreach (['canvas', 'surface'] as $ground) {
                $this->assertGreaterThanOrEqual(4.5, $this->ratio($t['ink-2'], $t[$ground]), "{$theme}: ink-2 sobre {$ground}");
            }
        }
    }

    /** @return array<string, array{light: array<string, string>, dark: array<string, string>}> tom → variáveis `--tag-*` */
    private function tagTones(): array
    {
        $css = $this->css();
        $tones = [];

        foreach (TagColor::cases() as $tone) {
            $name = preg_quote($tone->value, '/');
            $this->assertSame(1, preg_match('/(?<!\.dark )\.tag-'.$name.'\s*\{([^}]*)\}/', $css, $light), "claro: .tag-{$tone->value}");
            $this->assertSame(1, preg_match('/\.dark \.tag-'.$name.'\s*\{([^}]*)\}/', $css, $dark), "escuro: .tag-{$tone->value}");

            foreach (['light' => $light[1], 'dark' => $dark[1]] as $theme => $block) {
                preg_match_all('/--tag-(bg|fg|line):\s*(#[0-9a-fA-F]{6})\s*;/', $block, $m, PREG_SET_ORDER);
                $tones[$tone->value][$theme] = array_column($m, 2, 1);
            }
        }

        return $tones;
    }

    public function test_cada_tom_de_etiqueta_tem_texto_legivel_e_contorno_visivel_nos_dois_temas(): void
    {
        $surface = ['light' => $this->themes()['light']['surface'], 'dark' => $this->themes()['dark']['surface']];

        foreach ($this->tagTones() as $tone => $themes) {
            foreach ($themes as $theme => $v) {
                $this->assertSame(['bg', 'fg', 'line'], array_keys(array_intersect_key(['bg' => 1, 'fg' => 1, 'line' => 1], $v)), "{$tone}/{$theme}");
                $this->assertGreaterThanOrEqual(4.5, $this->ratio($v['fg'], $v['bg']), "{$theme}: tag-{$tone} fg sobre bg");
                $this->assertGreaterThanOrEqual(3.0, $this->ratio($v['line'], $surface[$theme]), "{$theme}: tag-{$tone} contorno sobre surface");
            }
        }
    }

    public function test_texto_da_etiqueta_da_conversa_e_legivel_sobre_o_fundo_translucido_nos_dois_temas(): void
    {
        foreach ($this->tagTones() as $tone => $themes) {
            foreach ($themes as $theme => $v) {
                $surface = $this->themes()[$theme]['surface'];
                $this->assertGreaterThanOrEqual(4.5, $this->ratio($v['fg'], $this->mix($v['line'], $surface, 0.15)), "{$theme}: tag-{$tone} fg sobre line/15");
            }
        }
    }

    /** O único tom de cinza das etiquetas é zinc, como o resto dos neutros (não o stone quente de antes). */
    public function test_tom_pedra_das_etiquetas_e_zinc(): void
    {
        $pedra = $this->tagTones()['pedra'];

        $this->assertSame(['bg' => '#f4f4f5', 'fg' => '#27272a', 'line' => '#71717a'], $pedra['light']);
        $this->assertSame(['bg' => '#3f3f46', 'fg' => '#e4e4e7', 'line' => '#a1a1aa'], $pedra['dark']);
        $this->assertSame('#71717a', TagColor::PEDRA->swatch());
    }

    public function test_o_swatch_do_tom_e_o_contorno_do_tema_claro(): void
    {
        foreach ($this->tagTones() as $tone => $themes) {
            $this->assertSame(strtolower(TagColor::from($tone)->swatch()), strtolower($themes['light']['line']), $tone);
        }
    }

    private function mix(string $top, string $bottom, float $alpha): string
    {
        $a = array_map('hexdec', str_split(ltrim($top, '#'), 2));
        $b = array_map('hexdec', str_split(ltrim($bottom, '#'), 2));

        return '#'.implode('', array_map(fn (int $i): string => sprintf('%02x', (int) round($a[$i] * $alpha + $b[$i] * (1 - $alpha))), [0, 1, 2]));
    }

    /** Cor de estado vem dos tokens (`ok`, `warn`, `danger`), não de paleta crua; e o stone quente não existe mais (os neutros são zinc). */
    public function test_nenhuma_view_usa_paleta_crua_de_estado_nem_stone(): void
    {
        // Ilustrações e ícones decorativos (mapa, tipos de arquivo) ficam de fora de propósito.
        $decorative = ['location.blade.php', 'media.blade.php', 'welcome.blade.php'];
        $offenders = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2).'/resources/views')) as $file) {
            if (! str_ends_with((string) $file, '.blade.php') || in_array(basename((string) $file), $decorative, true)) {
                continue;
            }

            foreach (file((string) $file) ?: [] as $n => $line) {
                $line = str_replace('dark:text-red-200!', '', $line); // exceção: vermelho do menu do canal no escuro (ver teste do menu)
                if (preg_match('/(?:bg|text|border|ring|fill|stroke|from|to|via|divide|outline|decoration)-(?:red|green|emerald|amber|yellow|orange|stone|sky|blue|cyan|teal|indigo|violet|purple|fuchsia|pink|rose|lime)-\d{2,3}/', $line, $m) === 1) {
                    $offenders[] = basename((string) $file).':'.($n + 1).' '.$m[0];
                }
            }
        }

        $this->assertSame([], $offenders);
    }

    public function test_bg_accent_content_nao_e_usado_porque_accent_content_e_cor_de_texto(): void
    {
        $offenders = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2).'/resources/views')) as $file) {
            if (! str_ends_with((string) $file, '.blade.php')) {
                continue;
            }
            foreach (file((string) $file) ?: [] as $n => $line) {
                if (str_contains($line, 'bg-accent-content')) {
                    $offenders[] = basename((string) $file).':'.($n + 1);
                }
            }
        }

        $this->assertSame([], $offenders);
    }

    public function test_botao_perigo_do_flux_tem_texto_branco_legivel_nos_dois_temas(): void
    {
        // O Flux pinta o botão `danger` com red-500 (claro) e red-600 (escuro), texto branco, e o hover troca de um para o outro.
        preg_match_all('/--color-red-(500|600):\s*(#[0-9a-fA-F]{6})\s*;/', $this->css(), $m);
        $red = array_combine($m[1], $m[2]);

        $this->assertArrayHasKey('500', $red);
        $this->assertArrayHasKey('600', $red);
        $this->assertNotSame($red['500'], $red['600'], 'o hover precisa mudar de tom');
        $this->assertGreaterThanOrEqual(4.5, $this->ratio('#ffffff', $red['500']), 'claro: branco sobre red-500');
        $this->assertGreaterThanOrEqual(4.5, $this->ratio('#ffffff', $red['600']), 'escuro: branco sobre red-600');
    }

    /** O menu do canal (Flux) pinta o fundo de zinc-700 no escuro e o item ativo de red-400/20; os itens destrutivos usam `text-danger!` no claro e `dark:text-red-200!` no escuro, e os dois passam 4,5:1. */
    public function test_vermelho_do_menu_do_canal_passa_sobre_o_fundo_do_menu_e_o_hover_nos_dois_temas(): void
    {
        $view = (string) file_get_contents(dirname(__DIR__, 2).'/resources/views/livewire/settings/channel-card.blade.php');
        $this->assertSame(3, substr_count($view, 'data-testid="acao-destrutiva"'));
        $this->assertSame(3, preg_match_all('/class="[^"]*\btext-danger![^"]*\bdark:text-red-200![^"]*"\s+data-testid="acao-destrutiva"/', $view));

        $t = $this->themes();
        $casos = [['light', $t['light']['danger'], ['#ffffff', '#fef2f2']], ['dark', '#fecaca', ['#3f3f46', $this->mix('#f87171', '#3f3f46', 0.2)]]];

        foreach ($casos as [$theme, $cor, $grounds]) {
            foreach ($grounds as $ground) {
                $this->assertGreaterThanOrEqual(4.5, $this->ratio($cor, $ground), "{$theme}: vermelho do menu sobre {$ground}");
            }
        }
    }

    public function test_foco_do_teclado_tem_anel_proprio_visivel_nos_dois_temas(): void
    {
        $this->assertMatchesRegularExpression('/:focus-visible[^{]*\{[^}]*outline:\s*2px solid var\(--color-accent-content\)/', $this->css());

        foreach ($this->themes() as $theme => $t) {
            foreach (['canvas', 'surface'] as $ground) {
                $this->assertGreaterThanOrEqual(3.0, $this->ratio($t['accent-content'], $t[$ground]), "{$theme}: anel de foco sobre {$ground}");
            }
        }
    }

    public function test_views_nao_usam_amber_cru_o_aviso_e_o_token_warn(): void
    {
        $offenders = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2).'/resources/views')) as $file) {
            if (! str_ends_with((string) $file, '.blade.php')) {
                continue;
            }
            foreach (file((string) $file) ?: [] as $n => $line) {
                if (preg_match('/(?<![\w-])(?:bg|text|border|ring|fill)-amber-\d/', $line)) {
                    $offenders[] = basename((string) $file).':'.($n + 1);
                }
            }
        }

        $this->assertSame([], $offenders, 'amber-* não acompanha o tema escuro: use bg-warn/10, border-warn/30, text-warn');
    }

    public function test_layout_de_pagina_reserva_a_barra_de_rolagem(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css');

        $this->assertMatchesRegularExpression('/html:has\(\[data-page-layout\]\)[^{]*\{[^}]*scrollbar-gutter\s*:\s*stable/', $css);
    }

    /** Layouts de entrada (`layouts/auth/`) ficam de fora: entram na fatia 6 do redesenho, com fundo e cartão próprios. */
    public function test_layouts_nao_usam_zinc_nem_branco_cru(): void
    {
        $layouts = dirname(__DIR__, 2).'/resources/views/layouts';
        $fixed = [$layouts.'/app.blade.php', $layouts.'/inbox.blade.php', $layouts.'/setup.blade.php'];
        $app = glob($layouts.'/app/*.blade.php') ?: [];
        $this->assertNotEmpty($app, 'layouts/app/ sem arquivos: o glob não achou nada');
        $offenders = [];
        foreach ([...$fixed, ...$app] as $file) {
            $this->assertFileExists($file);
            foreach (file($file) ?: [] as $n => $line) {
                if (preg_match('/bg-white|dark:bg-zinc-|border-zinc-|var\(--color-zinc-/', $line, $m) === 1) {
                    $offenders[] = basename($file).':'.($n + 1).' '.$m[0];
                }
            }
        }

        $this->assertSame([], $offenders, 'use bg-surface, bg-canvas e border-line');
    }
}
