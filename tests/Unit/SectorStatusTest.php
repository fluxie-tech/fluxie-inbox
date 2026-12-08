<?php

namespace Tests\Unit;

use App\Enums\SectorStatus;
use PHPUnit\Framework\TestCase;

class SectorStatusTest extends TestCase
{
    public function test_receiving_lista_os_status_que_recebem_tickets(): void
    {
        $this->assertSame(['ativo', 'fora_do_menu'], SectorStatus::receiving());
    }
}
