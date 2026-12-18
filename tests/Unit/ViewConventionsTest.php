<?php

namespace Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

use function basename;
use function dirname;
use function file_get_contents;
use function glob;
use function preg_match;
use function preg_match_all;
use function preg_quote;
use function preg_replace;
use function str_ends_with;
use function str_replace;
use function strlen;
use function substr;
use function substr_count;

/** Convenções de view que evitam defeito: CSP do Alpine, leitura, alvo de toque, layout e o diálogo de confirmação. */
class ViewConventionsTest extends TestCase
{
    /** @return array<string, string> caminho relativo → conteúdo, de todas as views Blade */
    private function views(): array
    {
        $root = dirname(__DIR__, 2).'/resources/views';
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        $out = [];

        foreach ($files as $file) {
            if (str_ends_with($file->getFilename(), '.blade.php')) {
                $out[str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1))] = (string) file_get_contents($file->getPathname());
            }
        }

        return $out;
    }

    /** `sr-only` numa `<table>` não se esconde: a tabela ignora a altura de 1 px e, fora do fluxo perto do fim da página, estica o documento e solta a barra lateral sticky. Envolva a tabela numa `<div class="sr-only">`. */
    public function test_sr_only_nunca_vai_direto_numa_tabela(): void
    {
        foreach ($this->views() as $path => $html) {
            preg_match_all('/<table\b[^>]*\bclass="[^"]*\bsr-only\b[^"]*"/', $html, $tabelas);

            $this->assertSame([], $tabelas[0], "{$path}: sr-only direto numa <table> estica a página e solta a barra lateral sticky; envolva a tabela numa <div class=\"sr-only\">");
        }
    }

    /** O build CSP do Alpine/Livewire aceita uma expressão só por atributo: duas instruções separadas por `;` dão "CSP Parser Error" e o gatilho morre calado. Vira método num `Alpine.data`. */
    public function test_expressao_de_evento_so_tem_uma_instrucao(): void
    {
        foreach ($this->views() as $path => $html) {
            preg_match_all('/(?:x-on:|@|wire:)[\w.:-]*="([^"]*;\s*[^"\s][^"]*)"/', $html, $expressoes);

            $this->assertSame([], $expressoes[1], "{$path}: expressão com `;` não passa no parser CSP; use um método do Alpine.data");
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
     * auditoria `docs/arquivo/2026-10-superpowers/audit/ux-audit.js` mede todos os alvos no navegador.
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

        $css = (string) preg_replace('/\s+/', ' ', (string) file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css'));
        foreach (['.bubble-menu', '.float-btn'] as $seletor) {
            $this->assertMatchesRegularExpression('/(?:^|[ }{])'.preg_quote($seletor, '/').' \{[^}]*min-width: 1\.5rem;[^}]*min-height: 1\.5rem/', $css, $seletor.' (alvo de 24 px)');
        }
        $this->assertMatchesRegularExpression('/\.float-btn--react \{[^}]*width: 1\.5rem;[^}]*height: 1\.5rem/', $css, 'reação flutuante');
    }

    /** Cor de selo só pelos tokens do tema: `flux:badge` com `color=` usa a paleta crua do Flux e escapa do claro/escuro e do contraste. */
    public function test_flux_badge_nao_usa_cor_da_paleta(): void
    {
        foreach ($this->views() as $path => $html) {
            $this->assertDoesNotMatchRegularExpression('/<flux:badge[^>]*\s:?color=/', $html, "{$path}: flux:badge com cor da paleta; use <x-status-badge>");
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
}
