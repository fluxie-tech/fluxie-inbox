<?php

namespace Tests\Feature\Inbox;

use App\Models\Channel;
use App\Models\Contact;
use App\Services\Inbox\ConversationNotStarted;
use App\Services\Inbox\ConversationPace;
use Illuminate\Cache\RateLimiter as CacheRateLimiter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class ConversationPaceTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    private Contact $contact;

    private ConversationPace $pace;

    protected function setUp(): void
    {
        parent::setUp();

        // No CI o cache é Redis; com o relógio simulado só o array acompanha.
        RateLimiter::swap(new CacheRateLimiter(Cache::store('array')));
        $this->travelTo(now()->startOfSecond());
        $this->channel = Channel::factory()->create();
        $this->contact = Contact::factory()->create();
        $this->pace = new ConversationPace;
    }

    private function contactKey(): string
    {
        return 'start-conversation:contact:'.$this->contact->id;
    }

    public function test_reserva_segura_o_canal_por_30_segundos_e_o_contato_por_uma_hora(): void
    {
        $this->pace->reserve($this->contact, $this->channel);

        $this->assertSame(30, RateLimiter::availableIn('start-conversation:channel:'.$this->channel->id));
        $this->assertSame(3600, RateLimiter::availableIn($this->contactKey()));
        $this->assertSame(1, RateLimiter::attempts($this->contactKey()));
    }

    public function test_recusa_diz_quantos_segundos_faltam_e_de_quem_e_o_limite(): void
    {
        $this->pace->reserve($this->contact, $this->channel);

        $this->travel(10)->seconds();
        try {
            $this->pace->reserve(Contact::factory()->create(), $this->channel);
            $this->fail('O canal deveria estar em espera.');
        } catch (ConversationNotStarted $e) {
            $this->assertSame('Aguarde 20 s para iniciar outra conversa neste canal.', $e->getMessage());
        }

        for ($i = 0; $i < 3; $i++) {
            $this->travel(31)->seconds();
            $this->pace->reserve($this->contact, $this->channel);
        }

        $this->travel(31)->seconds();
        try {
            $this->pace->reserve($this->contact, $this->channel);
            $this->fail('O contato deveria ter batido o teto.');
        } catch (ConversationNotStarted $e) {
            $this->assertMatchesRegularExpression('/^Aguarde \d+ s para iniciar outra conversa com este contato\.$/', $e->getMessage());
        }
    }

    public function test_devolver_tira_so_a_propria_reserva_e_a_espera_dura_uma_hora(): void
    {
        $this->pace->reserve($this->contact, $this->channel);
        $this->pace->release($this->contact, $this->channel);

        $this->assertSame(0, RateLimiter::attempts($this->contactKey()));

        // A devolução sem reserva grava a chave com a mesma validade das reservas.
        $other = Contact::factory()->create();
        $this->pace->release($other, $this->channel);
        $this->assertSame(3600, RateLimiter::availableIn('start-conversation:contact:'.$other->id));
    }
}
