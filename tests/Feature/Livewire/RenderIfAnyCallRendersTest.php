<?php

namespace Tests\Feature\Livewire;

use App\Enums\ChannelStatus;
use App\Enums\TicketStatus;
use App\Livewire\Alerts\Banner;
use App\Livewire\Hooks\RenderIfAnyCallRenders;
use App\Livewire\Inbox\Transcript;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Attributes\On;
use Livewire\Attributes\Renderless;
use Livewire\Component;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_key_exists;
use function array_map;

/** A regra global: a requisição redesenha se qualquer chamada não pediu `skipRender()` (a mesma do `#[Renderless]`). */
class RenderIfAnyCallRendersTest extends TestCase
{
    use RefreshDatabase;

    private Ticket $ticket;

    private Ticket $other;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->admin()->create();
        $channel = Channel::factory()->create(['status' => ChannelStatus::WORKING]);
        $this->ticket = Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => Contact::factory()->create()->id, 'status' => TicketStatus::EM_ATENDIMENTO]);
        $this->other = Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => Contact::factory()->create()->id]);
    }

    /** @return array{method: string, params: array<int, mixed>, path: string} */
    private function event(Ticket $ticket): array
    {
        return ['method' => '__dispatch', 'params' => ['echo-private:ticket.'.$ticket->id.',.ticket.updated', [['ticket_id' => $ticket->id]]], 'path' => ''];
    }

    public function test_skip_gravado_antes_das_chamadas_vale_ate_o_fim(): void
    {
        $component = new Banner;
        $hook = new RenderIfAnyCallRenders;
        $hook->setComponent($component);
        \Livewire\store($component)->set('skipRender', '<div>placeholder</div>');

        // Duas chamadas que não pedem skip: o do Livewire (placeholder do lazy, filho descartado) continua valendo.
        foreach ([1, 2] as $ignored) {
            $finish = $hook->call();
            $finish(null);
        }

        $this->assertSame('<div>placeholder</div>', $component->shouldSkipRender());
    }

    public function test_chamada_renderless_com_chamada_que_renderiza_redesenha(): void
    {
        // O evento do próprio ticket só redesenha o casco quando a lista muda: aqui, a primeira mensagem de um ticket vazio (e a volta a vazio).
        $screen = Livewire::actingAs($this->user)->test(Transcript::class, ['ticketId' => $this->ticket->id]);
        Message::factory()->for($this->ticket)->create();

        $screen->update(calls: [['method' => 'seen', 'params' => [], 'path' => ''], $this->event($this->ticket)]);
        $this->assertArrayHasKey('html', $screen->effects);

        // A volta a vazio vale para a nota apagada (o `newestId` das mensagens não recua).
        $note = TicketNote::factory()->for($this->other)->create();
        $other = Livewire::actingAs($this->user)->test(Transcript::class, ['ticketId' => $this->other->id])->assertSet('empty', false);
        $note->delete();
        $other->update(calls: [$this->event($this->other), ['method' => 'seen', 'params' => [], 'path' => '']]);
        $this->assertArrayHasKey('html', $other->effects);
    }

    /** @param  list<array<string, mixed>>  $calls */
    #[DataProvider('mapaDeOuvintes')]
    public function test_o_mapa_de_ouvintes_decide_o_voto_de_cada_chamada(array $calls, bool $renders): void
    {
        $screen = Livewire::test(MapsListeners::class);

        $screen->update(calls: array_map(fn (array $call): array => ['params' => [], 'path' => '', ...$call], $calls));

        $this->assertSame($renders, array_key_exists('html', $screen->effects));
    }

    /**
     * O Livewire já pula o render quando todas as chamadas são renderless; o gancho decide os casos mistos. Por isso cada caso começa
     * com uma chamada que pula o render sozinha: sem html só se a chamada seguinte também conta como voto de skip para o gancho.
     *
     * @return array<string, array{list<array<string, mixed>>, bool}>
     */
    public static function mapaDeOuvintes(): array
    {
        $dispatch = fn (string $event): array => ['method' => '__dispatch', 'params' => [$event, []]];
        $skips = ['method' => 'skipsItself'];

        return [
            'ouvinte sem chave, renderless' => [[$skips, $dispatch('quiet')], false],
            'ouvinte com chave e método, renderless' => [[$skips, $dispatch('keyed')], false],
            'o primeiro ouvinte do evento vale: o da classe renderiza' => [[$skips, $dispatch('both')], true],
            'um que renderiza entre os renderless' => [[$skips, $dispatch('quiet'), $dispatch('both'), $dispatch('keyed')], true],
            'primeiro parâmetro de método comum não é evento' => [[$skips, ['method' => 'renders', 'params' => ['quiet']]], true],
            'metadata renderless vale como voto de skip' => [[$skips, ['method' => 'renders', 'metadata' => ['renderless' => true]]], false],
        ];
    }
}

/** Componente de teste: ouvintes de formas diferentes. */
class MapsListeners extends Component
{
    /** @return array<array-key, string> */
    protected function getListeners(): array
    {
        return [
            'quiet',
            'both',
            'keyed' => 'onKeyed',
        ];
    }

    #[Renderless]
    public function quiet(): void {}

    #[Renderless]
    public function onKeyed(): void {}

    public function both(): void {}

    #[On('both'), Renderless]
    public function bothSkips(): void {}

    public function renders(): void {}

    public function skipsItself(): void
    {
        $this->skipRender();
    }

    public function render(): string
    {
        return '<div></div>';
    }
}
