<?php

namespace Tests\Feature\Inbox;

use App\Enums\TagScope;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Tag;
use App\Models\Ticket;
use App\Support\TicketQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketQueueTagTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<int> */
    private function idsComEtiqueta(int $tagId): array
    {
        $query = Ticket::query()->orderBy('id');
        TicketQueue::withTag($query, $tagId);

        return $query->pluck('id')->all();
    }

    public function test_etiqueta_do_contato_vale_pelo_contato_e_a_da_conversa_pelo_ticket(): void
    {
        $channel = Channel::factory()->create();
        $doContato = Tag::factory()->create(['scope' => TagScope::CONTATO]);
        $daConversa = Tag::factory()->create(['scope' => TagScope::CONVERSA]);
        $contato = Contact::factory()->create();
        $contato->tags()->attach($doContato);
        $comTagDoContato = Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => $contato->id]);
        $comTagDaConversa = Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => Contact::factory()->create()->id]);
        $comTagDaConversa->tags()->attach($daConversa);
        Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => Contact::factory()->create()->id]);

        $this->assertSame([$comTagDoContato->id], $this->idsComEtiqueta($doContato->id));
        $this->assertSame([$comTagDaConversa->id], $this->idsComEtiqueta($daConversa->id));
    }

    public function test_etiqueta_que_nao_existe_mais_nao_casa_com_nada(): void
    {
        Ticket::factory()->create(['channel_id' => Channel::factory()->create()->id]);

        $this->assertSame([], $this->idsComEtiqueta(999999));
    }
}
