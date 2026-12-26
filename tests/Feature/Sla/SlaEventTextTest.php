<?php

namespace Tests\Feature\Sla;

use App\Models\TicketEvent;
use App\Support\TicketEventText;
use Tests\TestCase;

class SlaEventTextTest extends TestCase
{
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
