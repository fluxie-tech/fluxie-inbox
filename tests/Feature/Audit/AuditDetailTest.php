<?php

namespace Tests\Feature\Audit;

use Dom\HTMLDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuditDetailTest extends TestCase
{
    /** @return array<string, array{string, string}> texto inteiro → começo que fica no resumo */
    public static function textosLongos(): array
    {
        $arquivo = 'fluxie-2026-12-20-1317-manual-v0.12.3-rc.4.dump';
        $url = 'https://cdn.exemplo.test/imagens/2026/12/foto-do-produto.png';
        $pasta = 'https://cdn.exemplo.test/'.str_repeat('pasta-comprida/', 6);

        return [
            'frase comum para na palavra' => ['Cliente pediu segunda via e prazo para pagar o boleto que venceu na semana passada.', 'Cliente pediu segunda via e prazo para pagar'],
            'nome de arquivo inteiro' => ["{$arquivo} · Restauração concluída e conferida.", $arquivo],
            'URL comum inteira' => ["{$url} (img-src) em https://app.exemplo.test/inbox", $url],
            'URL gigante corta depois do separador' => [$pasta.str_repeat('x', 60).' (img-src)', $pasta],
            'palavra gigante sem separador corta no teto' => [str_repeat('x', 200), str_repeat('x', 120)],
        ];
    }

    #[DataProvider('textosLongos')]
    public function test_resumo_nao_parte_arquivo_nem_url_comum_e_com_o_resto_da_o_texto_inteiro(string $detail, string $head): void
    {
        $html = HTMLDocument::createFromString((string) $this->blade('<x-audit-detail :$detail code="x" />', ['detail' => $detail]), LIBXML_NOERROR);
        $summary = trim($html->querySelector('summary')->textContent);
        // Só o espaço da junção some: ele vira a quebra de linha entre o resumo e o resto.
        $rest = trim($html->querySelector('details > div')->textContent);

        $this->assertSame($head.'…', $summary);
        $this->assertSame($detail, $head.(mb_substr($detail, mb_strlen($head), 1) === ' ' ? ' ' : '').$rest);
    }

    public function test_palavra_longa_sozinha_aparece_direto_sem_nada_para_abrir(): void
    {
        $detail = 'https://cdn.exemplo.test/imagens/2026/12/foto-do-produto-de-perto-e-de-longe.png';

        $this->blade('<x-audit-detail :$detail code="x" />', ['detail' => $detail])->assertSee($detail)->assertDontSee('<summary', false);
    }
}
