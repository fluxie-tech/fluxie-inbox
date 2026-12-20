<?php

namespace Tests\Feature\Livewire;

use App\Enums\ChannelStatus;
use App\Enums\TicketStatus;
use App\Livewire\Alerts\Banner;
use App\Livewire\Hooks\RenderIfAnyCallRenders;
use App\Livewire\Inbox\TicketTags;
use App\Livewire\Inbox\Transcript;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Attributes\On;
use Livewire\Attributes\Renderless;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_key_exists;
use function array_map;
use function str_contains;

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

    private function tags(): Testable
    {
        return Livewire::actingAs($this->user)->test(TicketTags::class, ['ticketId' => $this->ticket->id]);
    }

    /** @return array{method: string, params: array<int, mixed>, path: string} */
    private function event(Ticket $ticket): array
    {
        // O canal é sempre o do ticket do componente (`$this->ticket`); só o `ticket_id` do payload é do evento recebido.
        return ['method' => '__dispatch', 'params' => ['echo-private:ticket.'.$this->ticket->id.',.ticket.updated', [['ticket_id' => $ticket->id]]], 'path' => ''];
    }

    public function test_evento_de_outro_ticket_antes_do_proprio_ainda_redesenha(): void
    {
        $screen = $this->tags();
        $this->ticket->tags()->attach(Tag::factory()->create(['name' => 'Chegou depois']));

        $screen->update(calls: [$this->event($this->other), $this->event($this->ticket)]);

        $this->assertArrayHasKey('html', $screen->effects);
        $screen->assertSee('Chegou depois');
    }

    public function test_evento_de_outro_ticket_depois_do_proprio_ainda_redesenha(): void
    {
        $screen = $this->tags();
        $this->ticket->tags()->attach(Tag::factory()->create(['name' => 'Chegou antes']));

        $screen->update(calls: [$this->event($this->ticket), $this->event($this->other)]);

        $this->assertArrayHasKey('html', $screen->effects);
        $screen->assertSee('Chegou antes');
    }

    public function test_dois_eventos_que_nao_sao_do_componente_continuam_sem_redesenhar(): void
    {
        $screen = $this->tags();

        $screen->update(calls: [$this->event($this->other), $this->event($this->other)]);

        $this->assertArrayNotHasKey('html', $screen->effects);
    }

    public function test_faixa_com_evento_sem_mudanca_antes_do_refresh_redesenha(): void
    {
        $channel = Channel::query()->firstOrFail();
        $this->actingAs($this->user);
        $screen = Livewire::test(Banner::class);
        $channel->update(['name' => 'Loja Centro', 'status' => ChannelStatus::FAILED]);

        // O número de estourados não mudou (skipRender), mas o refresh da mesma requisição precisa do redesenho.
        $screen->update(calls: [
            ['method' => '__dispatch', 'params' => ['echo-private:inbox,.ticket.updated', [[]]], 'path' => ''],
            ['method' => '__dispatch', 'params' => ['alerts-refresh', []], 'path' => ''],
        ]);

        $this->assertArrayHasKey('html', $screen->effects);
        $screen->assertSee('Loja Centro');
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

    public function test_chamada_renderless_com_evento_ignorado_continua_sem_redesenhar(): void
    {
        $screen = Livewire::actingAs($this->user)->test(Transcript::class, ['ticketId' => $this->ticket->id]);

        $screen->update(calls: [['method' => 'seen', 'params' => [], 'path' => ''], $this->event($this->other)]);

        $this->assertArrayNotHasKey('html', $screen->effects);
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
        $other->update(calls: [['method' => '__dispatch', 'params' => ['echo-private:ticket.'.$this->other->id.',.ticket.updated', [['ticket_id' => $this->other->id]]], 'path' => ''], ['method' => 'seen', 'params' => [], 'path' => '']]);
        $this->assertArrayHasKey('html', $other->effects);
    }

    public function test_skip_do_hydrate_vence_a_chamada_que_renderiza_pelo_pipeline_real(): void
    {
        $screen = Livewire::test(SkipsRenderOnHydrate::class);

        $screen->update(calls: [['method' => 'bump', 'params' => [], 'path' => '']]);

        $this->assertArrayNotHasKey('html', $screen->effects);
    }

    public function test_app_nao_usa_json_nem_island_sem_ajustar_o_gancho(): void
    {
        $uses = [];

        foreach ([[base_path('app'), 'Livewire\Attributes\Json'], [resource_path('views'), '@island']] as [$dir, $needle]) {
            foreach (File::allFiles($dir) as $file) {
                if (str_contains($file->getContents(), $needle)) {
                    $uses[] = $file->getPathname();
                }
            }
        }

        $this->assertSame([], $uses, 'app/Livewire/Hooks/RenderIfAnyCallRenders.php não conhece #[Json] nem @island: os ganchos de chamada desses recursos rodam antes do gancho e o voto de skip da requisição se perde. Ajuste o gancho antes de usar.');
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
            'dois ouvintes renderless: o segundo também está no mapa' => [[$skips, $dispatch('quiet'), $dispatch('keyed')], false],
            'o primeiro ouvinte do evento vale: o da classe renderiza' => [[$skips, $dispatch('both')], true],
            'um que renderiza entre os renderless' => [[$skips, $dispatch('quiet'), $dispatch('both'), $dispatch('keyed')], true],
            'primeiro parâmetro de método comum não é evento' => [[$skips, ['method' => 'renders', 'params' => ['quiet']]], true],
            'metadata renderless vale como voto de skip' => [[$skips, ['method' => 'renders', 'metadata' => ['renderless' => true]]], false],
            'o mapa é lido uma vez por requisição' => [[$dispatch('shift'), $dispatch('late')], true],
        ];
    }

    public function test_evento_nas_duas_fontes_usa_o_metodo_que_o_livewire_usa(): void
    {
        $screen = Livewire::test(ListensFromBothSources::class);

        $screen->update(calls: [['method' => '__dispatch', 'params' => ['ping', []], 'path' => '']]);

        $this->assertSame(1, ListensFromBothSources::$pings, 'o Livewire chama o ouvinte de getListeners()');
        $this->assertArrayHasKey('html', $screen->effects, 'o método que o Livewire chama (ping) não é renderless');
    }
}

/** Componente de teste: o mesmo evento em `getListeners()` (renderiza) e em `#[On]` (renderless). */
class ListensFromBothSources extends Component
{
    public static int $pings = 0;

    /** @return list<string> */
    protected function getListeners(): array
    {
        return ['ping'];
    }

    public function ping(): void
    {
        self::$pings++;
    }

    #[On('ping'), Renderless]
    public function onPing(): void {}

    public function render(): string
    {
        return '<div></div>';
    }
}

/** Componente de teste: o Livewire grava `skipRender` no hydrate, antes de qualquer chamada. */
class SkipsRenderOnHydrate extends Component
{
    public int $n = 0;

    public function hydrate(): void
    {
        $this->skipRender();
    }

    public function bump(): void
    {
        $this->n++;
    }

    public function render(): string
    {
        return '<div>{{ $n }}</div>';
    }
}

/** Componente de teste: ouvintes de formas diferentes; o mapa de eventos muda depois do `shift` (modo b). */
class MapsListeners extends Component
{
    public string $mode = 'a';

    /** @return array<array-key, string> */
    protected function getListeners(): array
    {
        return [
            'quiet',
            'shift',
            'both',
            'keyed' => 'onKeyed',
            'late' => $this->mode === 'a' ? 'lateRenders' : 'lateQuiet',
        ];
    }

    #[Renderless]
    public function quiet(): void {}

    #[Renderless]
    public function onKeyed(): void {}

    public function both(): void {}

    #[On('both'), Renderless]
    public function bothSkips(): void {}

    public function lateRenders(): void {}

    #[Renderless]
    public function lateQuiet(): void {}

    #[Renderless]
    public function shift(): void
    {
        $this->mode = 'b';
    }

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
