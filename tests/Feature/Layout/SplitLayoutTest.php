<?php

namespace Tests\Feature\Layout;

use App\Enums\UserRole;
use App\Livewire\Settings\Backups;
use App\Livewire\Settings\System;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Configuração e Relatórios em duas colunas só a partir de 2xl: abaixo disso o desenho é o de sempre. */
class SplitLayoutTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string, bool}> url → a página usa `width="split"` (seção mais larga em 2xl) */
    public static function paginas(): array
    {
        return [
            'sistema' => ['/configuracoes/sistema', true],
            'backups' => ['/configuracoes/backups', false],
            'canais' => ['/configuracoes/canais', false],
            'horario' => ['/configuracoes/horario', true],
            'alertas' => ['/settings/alerts', true],
            'seguranca' => ['/settings/security', true],
            'relatorios' => ['/relatorios', false],
        ];
    }

    private function xpath(string $url): \DOMXPath
    {
        $html = (string) $this->actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->withSession(['auth.password_confirmed_at' => time()])->get($url)->assertOk()->getContent();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new \DOMXPath($dom);
    }

    #[DataProvider('paginas')]
    public function test_a_grade_de_duas_colunas_e_so_de_2xl(string $url, bool $split): void
    {
        $xpath = $this->xpath($url);
        $grade = $xpath->query('//*[@data-testid="split-grid"]');
        $this->assertSame(1, $grade->length);

        $tokens = preg_split('/\s+/', trim($grade->item(0)?->getAttribute('class') ?? '')) ?: [];
        $this->assertContains('2xl:grid-cols-2', $tokens);
        $this->assertContains('grid', $tokens);

        foreach ($tokens as $token) {
            $this->assertMatchesRegularExpression('/^(grid|gap-\d+|mt-6|2xl:.+)$/', $token, "classe sem 2xl: na grade de {$url}");
        }

        // Quem ocupa as duas colunas também só o faz em 2xl.
        foreach ($xpath->query('//*[@data-testid="split-grid"]/*') as $filho) {
            foreach (preg_split('/\s+/', $filho->getAttribute('class')) ?: [] as $token) {
                if (str_contains($token, 'col-span')) {
                    $this->assertSame('2xl:col-span-2', $token);
                }
            }
        }
    }

    #[DataProvider('paginas')]
    public function test_a_secao_so_alarga_em_2xl_nas_paginas_split(string $url, bool $split): void
    {
        $xpath = $this->xpath($url);

        if (! $split) {
            $this->assertSame(0, $xpath->query('//section[contains(@class, "2xl:max-w-7xl")]')->length);

            return;
        }

        $secao = $xpath->query('//section[contains(@class, "max-w-4xl")]');
        $this->assertSame(1, $secao->length);
        $this->assertStringContainsString('2xl:max-w-7xl', $secao->item(0)?->getAttribute('class') ?? '');
    }

    /** @return array<string, array{class-string, string, string}> */
    public static function condicionais(): array
    {
        return [
            'sistema com problema' => [System::class, 'problem', '//p[@role="alert"]'],
            'backup com problema de restauração' => [Backups::class, 'problem', '//*[@data-restore-problem]'],
        ];
    }

    #[DataProvider('condicionais')]
    public function test_painel_condicional_ocupa_as_duas_colunas_em_2xl(string $componente, string $prop, string $query): void
    {
        $html = Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test($componente)->set($prop, 'Falhou.')->html();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $alvo = (new \DOMXPath($dom))->query($query);

        $this->assertSame(1, $alvo->length);
        $this->assertStringContainsString('2xl:col-span-2', $alvo->item(0)?->getAttribute('class') ?? '');
    }
}
