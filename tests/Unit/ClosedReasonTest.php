<?php

namespace Tests\Unit;

use App\Enums\ClosedReason;
use PHPUnit\Framework\TestCase;

class ClosedReasonTest extends TestCase
{
    /** Relatórios ficam com "ticket"; as telas do atendente dizem "conversa". */
    public function test_so_o_motivo_que_cita_ticket_muda_nas_telas_do_atendente(): void
    {
        $this->assertSame('Mesclado em outro ticket do mesmo cliente', ClosedReason::MESCLADO->label());
        $this->assertSame('Mesclada em outra conversa do mesmo cliente', ClosedReason::MESCLADO->screenLabel());
        $this->assertSame(ClosedReason::INATIVIDADE->label(), ClosedReason::INATIVIDADE->screenLabel());
    }
}
