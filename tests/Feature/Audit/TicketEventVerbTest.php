<?php

namespace Tests\Feature\Audit;

use App\Support\TicketEventText;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_keys;

class TicketEventVerbTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function verbos(): array
    {
        return [
            'transferência' => ['transferred', 'transferiu'],
            'assumir' => ['claimed', 'assumiu'],
            'encerrar' => ['closed', 'encerrou'],
            'SLA estourado' => ['sla_breached', 'estourou o SLA'],
            'alarme do SLA silenciado' => ['sla_alarm_muted', 'silenciou o alarme do SLA'],
            'alarme do SLA religado' => ['sla_alarm_unmuted', 'religou o alarme do SLA'],
            'transferência desfeita' => ['transfer_undone', 'desfez a transferência'],
            'encerramento desfeito' => ['close_undone', 'desfez o encerramento'],
            'ticket reaberto' => ['reopened', 'reabriu o ticket'],
            'Automação encaminhou' => ['bot_handoff', 'encaminhou'],
        ];
    }

    #[DataProvider('verbos')]
    public function test_acao_vira_verbo_por_extenso_no_passado(string $type, string $verbo): void
    {
        $this->assertSame($verbo, TicketEventText::verb($type));
    }

    public function test_todo_tipo_de_evento_tem_verbo(): void
    {
        $this->assertSame(array_keys(TicketEventText::TYPES), array_keys(TicketEventText::VERBS));
    }

    public function test_tipo_desconhecido_cai_no_rotulo_em_vez_de_quebrar(): void
    {
        $this->assertSame('tipo-novo', TicketEventText::verb('tipo-novo'));
    }
}
