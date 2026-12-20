<?php

namespace Tests\Feature\Inbox;

use App\Models\Contact;
use App\Services\Inbox\SpecialContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

use function ksort;

/** Quais dos cartões de contato de uma página já são contato cadastrado (uma consulta só). */
class SpecialContentKnownContactsTest extends TestCase
{
    use RefreshDatabase;

    public function test_marca_cada_primeiro_telefone_cadastrado_com_e_sem_o_nono_digito(): void
    {
        Contact::factory()->create(['wa_id' => '5516999990001@c.us']);
        Contact::factory()->create(['wa_id' => '551190000002@c.us']);
        Contact::factory()->create(['wa_id' => '5521988880003@c.us']);

        $known = SpecialContent::knownWaIds([
            "Contato: Ana (+55 16 99999-0001)\nContato: Beto (+55 11 99000-0002)",
            'Contato: Carla (+55 16 99999-0001, +55 21 98888-0003)',
            'Contato: Sem cadastro (+55 31 97777-0004)',
        ]);

        ksort($known);
        $this->assertSame(['551190000002@c.us' => true, '5516999990001@c.us' => true], $known);
    }

    public function test_sem_telefone_nenhum_nao_consulta_o_banco(): void
    {
        $this->assertSame([], SpecialContent::knownWaIds(['Contato: Ana', 'texto qualquer']));
        $this->assertSame([], SpecialContent::knownWaIds([]));
    }
}
