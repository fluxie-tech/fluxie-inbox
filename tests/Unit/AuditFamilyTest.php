<?php

namespace Tests\Unit;

use App\Enums\AuditAction;
use App\Enums\AuditFamily;
use App\Support\TicketEventText;
use PHPUnit\Framework\TestCase;

class AuditFamilyTest extends TestCase
{
    public function test_todo_tipo_gravado_tem_familia(): void
    {
        foreach ([...array_keys(TicketEventText::TYPES), ...array_column(AuditAction::cases(), 'value')] as $code) {
            $this->assertNotSame(AuditFamily::Unknown, AuditFamily::of($code), $code);
        }
    }

    public function test_vermelho_e_ambar_so_para_estouro_falha_e_aviso(): void
    {
        $tones = [];

        foreach ([...array_keys(TicketEventText::TYPES), ...array_column(AuditAction::cases(), 'value')] as $code) {
            $tones[AuditFamily::mark($code)['tone']][] = $code;
        }

        $this->assertSame(['sla_breached', 'restore.failed', 'update.failed'], $tones['danger']);
        $this->assertSame(['auth.login_failed', 'update.reverted', 'csp.violation'], $tones['warn']);
    }

    public function test_tipo_desconhecido_cai_em_neutro(): void
    {
        $this->assertSame(AuditFamily::Unknown, AuditFamily::of('tipo_novo'));
        $this->assertSame('neutral', AuditFamily::mark('tipo_novo')['tone']);
    }

    public function test_cada_tipo_tem_nome_proprio_para_se_distinguir_no_filtro(): void
    {
        $names = array_map(TicketEventText::auditName(...), array_keys(TicketEventText::TYPES));

        $this->assertSame($names, array_values(array_unique($names)));
    }
}
