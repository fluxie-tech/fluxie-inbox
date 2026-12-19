<?php

namespace Tests\Feature\Sla;

use App\Models\TicketEvent;
use App\Support\TicketEventText;
use Tests\TestCase;

class SlaEventTextTest extends TestCase
{
    public function test_rotulo_do_sla_estourado(): void
    {
        $this->assertSame('SLA estourado', TicketEventText::label('sla_breached'));
        $this->assertArrayHasKey('sla_breached', TicketEventText::TYPES);
    }

    public function test_detalhe_mostra_desde_quando_e_o_limite_no_fuso_de_brasilia(): void
    {
        $event = new TicketEvent(['type' => 'sla_breached', 'payload' => ['waiting_since' => '2026-10-30T13:00:00+00:00', 'due_at' => '2026-10-30T13:10:00+00:00']]);

        $this->assertSame('esperando desde 30/10 10:00, limite 30/10 10:10', TicketEventText::detail($event));
    }

    public function test_detalhe_sem_payload_valido_fica_vazio_em_vez_de_quebrar(): void
    {
        $this->assertSame('', TicketEventText::detail(new TicketEvent(['type' => 'sla_breached', 'payload' => null])));
        $this->assertSame('', TicketEventText::detail(new TicketEvent(['type' => 'sla_breached', 'payload' => ['waiting_since' => 'lixo', 'due_at' => 42]])));
    }

    public function test_detalhe_com_so_uma_das_datas_valida_fica_vazio(): void
    {
        $this->assertSame('', TicketEventText::detail(new TicketEvent(['type' => 'sla_breached', 'payload' => ['waiting_since' => '2026-10-30T13:00:00+00:00']])));
        $this->assertSame('', TicketEventText::detail(new TicketEvent(['type' => 'sla_breached', 'payload' => ['due_at' => '2026-10-30T13:10:00+00:00']])));
        $this->assertSame('', TicketEventText::detail(new TicketEvent(['type' => 'sla_breached', 'payload' => ['waiting_since' => 'lixo', 'due_at' => '2026-10-30T13:10:00+00:00']])));
    }

    public function test_numero_corrigido_mostra_de_e_para_e_esconde_o_que_nao_e_texto(): void
    {
        $this->assertSame('de (16) 99752-4950 para (16) 3333-4444', TicketEventText::detail(new TicketEvent(['type' => 'contact_phone_changed', 'payload' => ['from' => '5516997524950@c.us', 'to' => '551633334444@c.us']])));
        $this->assertSame('de Número oculto pelo WhatsApp para Número oculto pelo WhatsApp', TicketEventText::detail(new TicketEvent(['type' => 'contact_phone_changed', 'payload' => ['from' => 5516, 'to' => null]])));
    }
}
