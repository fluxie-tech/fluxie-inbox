<?php

namespace Tests\Feature\Contacts;

use App\Actions\Contacts\ContactTags;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Tag;
use App\Models\Ticket;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Duas conexões ao Postgres: a trava de quem etiqueta (dentro da transação do bot) não pode segurar mensagem nem ticket do contato. */
class ContactTagsLockTest extends TestCase
{
    use DatabaseTruncation;

    /** @var list<string> */
    protected $exceptTables = ['close_reasons'];

    protected function tearDown(): void
    {
        $this->truncateTablesForAllConnections();
        DB::purge('pgsql_b');

        parent::tearDown();
    }

    public function test_a_trava_da_etiqueta_nao_segura_mensagem_nem_ticket_do_contato(): void
    {
        $ticket = Ticket::factory()->for(Channel::factory())->create();
        $contact = $ticket->contact()->firstOrFail();
        $tag = Tag::factory()->contato()->create();
        $row = Message::factory()->for($ticket)->make()->getAttributes();

        config(['database.connections.pgsql_b' => config('database.connections.pgsql')]);
        $other = DB::connection('pgsql_b');

        DB::transaction(function () use ($contact, $tag, $other, $row, $ticket): void {
            $this->assertSame(ContactTags::ADDED, app(ContactTags::class)->add($contact, $tag->id));

            // Com a trava ainda aberta: se esperar, o timeout de 1 s lança exceção.
            $other->statement("set lock_timeout = '1000ms'");
            $other->table('messages')->insert($row);
            $other->table('tickets')->where('id', $ticket->id)->update(['contact_id' => $contact->id, 'last_inbound_at' => now()]);
        });

        $this->assertSame(1, Message::query()->where('ticket_id', $ticket->id)->count());
    }

    public function test_etiqueta_aplicada_por_outro_entre_a_checagem_e_a_trava_vira_ignorada(): void
    {
        $contact = Contact::factory()->create();
        $tag = Tag::factory()->contato()->create();

        // Simula o outro aplicador: logo depois da trava do contato, a ligação aparece (a checagem prévia já passou).
        DB::listen(function ($query) use ($contact, $tag): void {
            if (str_contains($query->sql, 'for no key update')) {
                DB::table('contact_tag')->insert(['contact_id' => $contact->id, 'tag_id' => $tag->id]);
            }
        });

        $this->assertSame(ContactTags::IGNORED, app(ContactTags::class)->add($contact, $tag->id));
        $this->assertSame(1, $contact->tags()->count());
    }

    public function test_quem_etiqueta_ao_mesmo_contato_continua_serializado(): void
    {
        $contact = Contact::factory()->create();

        config(['database.connections.pgsql_b' => config('database.connections.pgsql')]);
        $other = DB::connection('pgsql_b');

        DB::transaction(function () use ($contact, $other): void {
            Contact::query()->whereKey($contact->id)->lock('for no key update')->first();

            $other->statement("set lock_timeout = '300ms'");
            $this->expectException(QueryException::class);
            $other->transaction(fn () => $other->table('contacts')->where('id', $contact->id)->lock('for no key update')->first());
        });
    }
}
