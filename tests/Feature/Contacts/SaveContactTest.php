<?php

namespace Tests\Feature\Contacts;

use App\Actions\Contacts\CreateContact;
use App\Actions\Contacts\SaveContact;
use App\Models\Contact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

use function str_contains;

class SaveContactTest extends TestCase
{
    use RefreshDatabase;

    public function test_texto_vazio_vira_null_e_a_edicao_e_marcada(): void
    {
        $contact = Contact::factory()->create(['company' => 'Antiga']);

        $saved = app(SaveContact::class)($contact, ['name' => '  Ana  ', 'company' => '', 'email' => '   ', 'urls' => ['', ' https://a.com ']]);

        $fresh = $saved->fresh();
        $this->assertSame('Ana', $fresh?->name);
        $this->assertNull($fresh?->company);
        $this->assertNull($fresh?->email);
        $this->assertSame(['https://a.com'], $fresh?->urls);
        $this->assertNotNull($fresh?->edited_at);

        app(SaveContact::class)($contact, ['urls' => ['', '  ']]);
        $this->assertNull($contact->fresh()?->urls);
    }

    public function test_a_primeira_edicao_e_preservada_na_segunda(): void
    {
        $contact = Contact::factory()->create();
        $this->travelTo(now()->setTime(10, 0));
        app(SaveContact::class)($contact, ['name' => 'Um']);
        $first = $contact->fresh()?->edited_at;

        $this->travelTo(now()->addDay());
        app(SaveContact::class)($contact->fresh() ?? $contact, ['name' => 'Dois']);

        $this->assertEquals($first, $contact->fresh()?->edited_at);
    }

    public function test_telefone_principal_nao_muda_mesmo_se_vier_nos_dados(): void
    {
        $contact = Contact::factory()->create(['wa_id' => '5516997524950@c.us']);

        app(SaveContact::class)($contact, ['name' => 'Ana', 'wa_id' => '5511111111111@c.us', 'google_resource_name' => 'people/x']);

        $this->assertSame('5516997524950@c.us', $contact->fresh()?->wa_id);
        $this->assertNull($contact->fresh()?->google_resource_name);
    }

    public function test_criar_normaliza_o_telefone_e_nao_duplica(): void
    {
        $first = app(CreateContact::class)('(16) 99752-4950', '  Ana  ');
        $again = app(CreateContact::class)('+55 16 99752-4950', 'Outra');

        $this->assertSame('5516997524950@c.us', $first['contact']->wa_id);
        $this->assertTrue($first['created']);
        $this->assertNotNull($first['contact']->edited_at);
        $this->assertSame($first['contact']->id, $again['contact']->id);
        $this->assertFalse($again['created']);
        $this->assertSame('Ana', $again['contact']->fresh()?->name);
        $this->assertSame(1, Contact::query()->count());
    }

    public function test_criar_com_telefone_invalido_recusa_no_campo_do_telefone(): void
    {
        try {
            app(CreateContact::class)('123', 'Ana');
            $this->fail('Era esperado ValidationException.');
        } catch (ValidationException $e) {
            $this->assertSame(['Telefone inválido: informe o DDD e o número.'], $e->errors()['phone']);
        }

        $this->assertSame(0, Contact::query()->count());
    }

    public function test_celular_com_ou_sem_o_nono_digito_abre_o_mesmo_contato(): void
    {
        $semNove = Contact::factory()->create(['wa_id' => '551187654321@c.us']);

        $result = app(CreateContact::class)('(11) 98765-4321', 'Ana');

        $this->assertSame($semNove->id, $result['contact']->id);
        $this->assertFalse($result['created']);
        $this->assertSame(1, Contact::query()->count());

        $comNove = Contact::factory()->create(['wa_id' => '5521987654321@c.us']);

        $this->assertSame($comNove->id, app(CreateContact::class)('(21) 8765-4321', 'Bia')['contact']->id);
    }

    public function test_corrida_no_cadastro_nao_estoura_o_indice_unico(): void
    {
        $fired = false;
        // O concorrente grava logo depois da consulta de existência e antes do insert, como numa corrida de verdade.
        DB::listen(function ($query) use (&$fired): void {
            if (! $fired && str_contains($query->sql, '"wa_id" in')) {
                $fired = true;
                DB::table('contacts')->insert(['wa_id' => '5516997524950@c.us', 'name' => 'Concorrente', 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        $result = app(CreateContact::class)('(16) 99752-4950', 'Ana');

        $this->assertFalse($result['created']);
        $this->assertSame('Concorrente', $result['contact']->name);
        $this->assertSame(1, Contact::query()->count());
    }
}
