<?php

namespace Tests\Feature\Contacts;

use App\Actions\Contacts\SaveContact;
use App\Events\ContactUpdated;
use App\Models\Contact;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class ContactUpdatedTest extends TestCase
{
    use RefreshDatabase;

    public function test_salvar_pela_ficha_avisa_as_telas(): void
    {
        $contact = Contact::factory()->create();
        Event::fake([ContactUpdated::class]);

        (new SaveContact)($contact, ['name' => 'Novo']);

        Event::assertDispatchedTimes(ContactUpdated::class, 1);
        Event::assertDispatched(ContactUpdated::class, fn (ContactUpdated $e) => $e->contactId === $contact->id);
    }

    public function test_contato_novo_avisa_as_telas(): void
    {
        Event::fake([ContactUpdated::class]);

        Contact::factory()->create();

        Event::assertDispatched(ContactUpdated::class);
    }

    public function test_so_colunas_de_controle_nao_avisam(): void
    {
        $contact = Contact::factory()->create();
        Event::fake([ContactUpdated::class]);

        $contact->forceFill(['google_synced_at' => now(), 'avatar_checked_at' => now()])->save();

        Event::assertNotDispatched(ContactUpdated::class);
    }

    public function test_foto_nova_avisa(): void
    {
        $contact = Contact::factory()->create();
        Event::fake([ContactUpdated::class]);

        $contact->forceFill(['avatar_url' => 'https://cdn.example/a.jpg'])->save();

        Event::assertDispatched(ContactUpdated::class);
    }

    public function test_payload_so_tem_o_id(): void
    {
        $event = new ContactUpdated(7);

        $this->assertEquals([new PrivateChannel('inbox')], $event->broadcastOn());
        $this->assertSame('private-inbox', $event->broadcastOn()[0]->name);
        $this->assertSame('contact.updated', $event->broadcastAs());
        $this->assertSame(['contact_id' => 7], $event->broadcastWith());
        $this->assertSame('realtime', $event->broadcastQueue());
    }
}
