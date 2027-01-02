<?php

namespace Tests\Unit;

use App\Enums\ClosedReason;
use PHPUnit\Framework\TestCase;

class ClosedReasonTest extends TestCase
{
    /** Relatórios ficam com "ticket" no masculino; as telas do atendente falam da conversa. */
    public function test_nas_telas_do_atendente_o_motivo_fala_da_conversa(): void
    {
        $this->assertSame('Mesclado em outro ticket do mesmo cliente', ClosedReason::MESCLADO->label());
        $this->assertSame('Mesclada em outra conversa do mesmo cliente', ClosedReason::MESCLADO->screenLabel());
        $this->assertSame('Encerrado por inatividade', ClosedReason::INATIVIDADE->label());
        $this->assertSame('Encerrada por inatividade', ClosedReason::INATIVIDADE->screenLabel());
        $this->assertSame('Encerrada por atendente', ClosedReason::MANUAL->screenLabel());
        $this->assertSame('Encerrada pela Automação', ClosedReason::BOT->screenLabel());
        $this->assertSame('Histórico importado', ClosedReason::IMPORTADO->screenLabel());
    }
}
