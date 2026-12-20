<?php

namespace Tests\Feature\Contacts;

use App\Actions\Contacts\ContactTags;
use App\Enums\TicketStatus;
use App\Events\TicketUpdated;
use App\Models\Contact;
use App\Models\Tag;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** O que a ação devolve e quando ela avisa a fila: só quem de fato mudou as etiquetas do contato dispara o aviso. */
class ContactTagsTest extends TestCase
{
    use RefreshDatabase;

    private Contact $contact;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TicketUpdated::class]);
        $this->contact = Contact::factory()->create();
        Ticket::factory()->create(['contact_id' => $this->contact->id, 'status' => TicketStatus::AGUARDANDO]);
    }

    public function test_aplicar_avisa_a_fila_uma_vez_e_aplicar_de_novo_nao_avisa(): void
    {
        $tag = Tag::factory()->contato()->create();

        $this->assertSame(ContactTags::ADDED, app(ContactTags::class)->add($this->contact, $tag->id));
        $this->assertSame(ContactTags::IGNORED, app(ContactTags::class)->add($this->contact, $tag->id));

        Event::assertDispatchedTimes(TicketUpdated::class, 1);
    }

    public function test_no_limite_a_etiqueta_nao_entra_e_ninguem_e_avisado(): void
    {
        $this->contact->tags()->attach(Tag::factory()->contato()->count(ContactTags::MAX_TAGS)->create());
        $extra = Tag::factory()->contato()->create();

        $this->assertSame(ContactTags::LIMIT, app(ContactTags::class)->add($this->contact, $extra->id));

        Event::assertNotDispatched(TicketUpdated::class);
    }

    public function test_remover_devolve_o_nome_e_avisa_a_fila_uma_vez(): void
    {
        $tag = Tag::factory()->contato()->create(['name' => 'VIP']);
        $this->contact->tags()->attach($tag);

        $this->assertSame(['removed' => true, 'name' => 'VIP'], app(ContactTags::class)->remove($this->contact, $tag->id));

        Event::assertDispatchedTimes(TicketUpdated::class, 1);
    }

    public function test_remover_o_que_o_contato_nao_tem_nao_avisa_e_etiqueta_inexistente_nao_tem_nome(): void
    {
        $other = Tag::factory()->contato()->create(['name' => 'Solta']);

        $this->assertSame(['removed' => false, 'name' => 'Solta'], app(ContactTags::class)->remove($this->contact, $other->id));
        $this->assertSame(['removed' => false, 'name' => null], app(ContactTags::class)->remove($this->contact, $other->id + 999));

        Event::assertNotDispatched(TicketUpdated::class);
    }
}
