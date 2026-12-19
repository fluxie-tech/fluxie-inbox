<?php

namespace Tests\Unit;

use App\Support\RecoverySummary;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RecoverySummaryTest extends TestCase
{
    /** @return array<string, array{array<mixed>, string}> */
    public static function frases(): array
    {
        return [
            'sem nenhum dado' => [[], 'Canal: 0 mensagens em 0 conversas'],
            'dados que não são número' => [['messages' => '5', 'conversations' => null, 'open' => 'x', 'limit' => '10'], 'Canal: 0 mensagens em 0 conversas'],
            'uma mensagem em uma conversa' => [['messages' => 1, 'conversations' => 1], 'Canal: 1 mensagem em 1 conversa'],
            'duas mensagens em duas conversas' => [['messages' => 2, 'conversations' => 2], 'Canal: 2 mensagens em 2 conversas'],
            'uma mensagem e duas conversas' => [['messages' => 1, 'conversations' => 2], 'Canal: 1 mensagem em 2 conversas'],
            'duas mensagens e uma conversa' => [['messages' => 2, 'conversations' => 1], 'Canal: 2 mensagens em 1 conversa'],
            'nenhuma aguardando não entra' => [['messages' => 3, 'conversations' => 1, 'open' => 0], 'Canal: 3 mensagens em 1 conversa'],
            'aguardando resposta' => [['messages' => 3, 'conversations' => 1, 'open' => 2], 'Canal: 3 mensagens em 1 conversa · 2 aguardando resposta'],
            'limite com separador de milhar' => [['messages' => 1234, 'conversations' => 9, 'limit' => 1234], 'Canal: 1234 mensagens em 9 conversas · limitada a 1.234 mensagens'],
            'limite zero ainda aparece' => [['messages' => 0, 'limit' => 0], 'Canal: 0 mensagens em 0 conversas · limitada a 0 mensagens'],
            'ignoradas lista vazia' => [['ignored' => []], 'Canal: 0 mensagens em 0 conversas'],
            'ignoradas que não é lista' => [['ignored' => 'grupo'], 'Canal: 0 mensagens em 0 conversas'],
            'ignoradas com motivos' => [['messages' => 5, 'conversations' => 1, 'ignored' => ['grupo' => 3, 'transmissão' => 1, 'sem conteúdo' => 2]], 'Canal: 5 mensagens em 1 conversa · ignoradas: 3 de grupo, 1 de transmissão, 2 sem conteúdo'],
            'ignoradas com contagem que não é número' => [['ignored' => ['grupo' => 'x']], 'Canal: 0 mensagens em 0 conversas · ignoradas: 0 de grupo'],
            'tudo junto' => [['messages' => 10, 'conversations' => 4, 'open' => 1, 'limit' => 5000, 'ignored' => ['sem conteúdo' => 1]], 'Canal: 10 mensagens em 4 conversas · 1 aguardando resposta · limitada a 5.000 mensagens · ignoradas: 1 sem conteúdo'],
        ];
    }

    /** @param  array<mixed>  $dados */
    #[DataProvider('frases')]
    public function test_detail(array $dados, string $esperado): void
    {
        $this->assertSame($esperado, RecoverySummary::detail($dados, 'Canal'));
    }
}
