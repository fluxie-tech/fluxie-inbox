<?php

namespace Tests\Feature\Bot;

use App\Actions\Contacts\ContactTags;
use App\Enums\ClosedReason;
use App\Enums\MessageOrigin;
use App\Enums\NoteOrigin;
use App\Enums\TicketStatus;
use App\Events\TicketQueued;
use App\Jobs\SendTicketMessageJob;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use App\Services\Bot\Effects\LiveEffects;
use App\Services\Team\UserActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LiveEffectsTest extends TestCase
{
    use RefreshDatabase;

    private Ticket $ticket;

    private Contact $contact;

    private LiveEffects $fx;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
        Queue::fake();
        Sleep::fake();
        Http::fake();
        $this->contact = Contact::factory()->create(['name' => 'Maria', 'wa_id' => '5516997524950@c.us']);
        $this->ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->connected()->create(['waha_session' => 'main'])->id,
            'contact_id' => $this->contact->id,
            'status' => TicketStatus::PENDENTE,
        ]);
        $this->fx = new LiveEffects($this->ticket);
    }

    public function test_say_grava_mensagem_do_bot_e_despacha_o_envio(): void
    {
        $this->fx->say('Oi');
        $this->fx->say('  ');

        $messages = Message::query()->where('ticket_id', $this->ticket->id)->get();
        $this->assertCount(1, $messages);
        $this->assertSame(MessageOrigin::BOT, $messages->first()->origin);
        $this->assertSame('Oi', $messages->first()->body);
        Queue::assertPushed(SendTicketMessageJob::class, 1);
    }

    /** O caminho vem do grafo: só a pasta `bot/` do disco local sai para o cliente; o resto do storage (backups, segredos) nunca. */
    public function test_midia_so_envia_arquivo_da_pasta_bot(): void
    {
        Storage::fake('local');
        Storage::fake('media');
        Storage::disk('local')->put('bot/catalogo.pdf', 'pdf');
        Storage::disk('local')->put('segredo.txt', 'x');

        $this->fx->media('segredo.txt', '');
        $this->fx->media('bot/../segredo.txt', '');
        $this->assertSame(0, Message::query()->where('ticket_id', $this->ticket->id)->count());

        $this->fx->media(' bot/catalogo.pdf ', '');
        $this->assertSame(1, Message::query()->where('ticket_id', $this->ticket->id)->count());
    }

    public function test_tag_note_close_e_save_contact_field_fazem_o_que_os_blocos_faziam(): void
    {
        $tag = Tag::factory()->create();

        $this->fx->tag($tag);
        $this->fx->tag($tag);
        $this->fx->note('Coletado: CNPJ');
        $this->fx->saveContactField('name', 'Ana');
        $this->fx->close();

        $this->assertSame([$tag->id], $this->ticket->tags()->pluck('tags.id')->all());
        $note = TicketNote::query()->where('ticket_id', $this->ticket->id)->sole();
        $this->assertSame(NoteOrigin::BOT, $note->origin);
        $this->assertSame('Coletado: CNPJ', $note->body);
        $this->assertSame('Ana', $this->contact->refresh()->name);
        $this->ticket->refresh();
        $this->assertSame(TicketStatus::ENCERRADO, $this->ticket->status);
        $this->assertSame(ClosedReason::BOT, $this->ticket->closed_reason);
    }

    /** @return array<string, array{bool, ?int, bool}> ativa, minutos desde o último uso (nulo = sem sinal), recebe */
    public static function quemRecebeDaAutomacao(): array
    {
        return [
            'ativa e em uso' => [true, 1, true],
            'ativa e sem uso há 10 min' => [true, 10, false],
            'ativa e sem sinal (offline)' => [true, null, false],
            'inativa' => [false, 1, false],
        ];
    }

    #[DataProvider('quemRecebeDaAutomacao')]
    public function test_enter_queue_so_atribui_a_quem_esta_ativo_e_em_uso(bool $active, ?int $minutesSinceUse, bool $receives): void
    {
        Event::fake([TicketQueued::class]);
        $sector = Sector::factory()->create(['name' => 'Vendas']);
        $agent = User::factory()->create(['active' => $active]);
        $agent->sectors()->attach($sector);
        $second = User::factory()->create(['active' => true]);
        $second->sectors()->attach($sector);

        if ($minutesSinceUse !== null) {
            $this->travelTo(now()->subMinutes($minutesSinceUse));
            app(UserActivity::class)->touch($agent);
            $this->travelBack();
        }

        $this->assertSame($receives ? $agent->id : null, $this->fx->enterQueue($sector, $agent));

        $this->ticket->refresh();
        $this->assertSame($receives ? TicketStatus::EM_ATENDIMENTO : TicketStatus::AGUARDANDO, $this->ticket->status);
        $this->assertSame($receives ? $agent->id : null, $this->ticket->assigned_user_id);

        if ($receives) {
            Event::assertNotDispatched(TicketQueued::class);
        } else {
            Event::assertDispatched(TicketQueued::class);
        }
    }

    public function test_wait_mostra_digitando_e_pausa(): void
    {
        $this->fx->wait(3);

        Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/api/startTyping'));
        Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/api/stopTyping'));
        Sleep::assertSlept(fn ($duration): bool => $duration->totalSeconds === 3.0);
    }

    /** As esperas somam até 60 s num job de 120 s: o "digitando" não pode gastar 15 s por chamada com o WAHA lento. */
    public function test_wait_nao_espera_o_waha_mais_de_3_segundos(): void
    {
        $timeouts = [];
        Http::fake(function ($request, array $options) use (&$timeouts) {
            $timeouts[] = $options['timeout'] ?? null;

            return Http::response([], 200);
        });

        $this->fx->wait(1);

        $this->assertSame([3, 3], $timeouts);
    }

    public function test_wait_nao_quebra_se_o_waha_falhar(): void
    {
        Http::fake(['*' => Http::response('erro', 500)]);

        $this->fx->wait(1);

        Sleep::assertSleptTimes(1);
    }

    public function test_tag_grava_no_contato_ou_no_ticket_conforme_o_escopo(): void
    {
        $contactTag = Tag::factory()->contato()->create();
        $ticketTag = Tag::factory()->create();
        $before = $this->contact->fresh();

        $this->fx->tag($contactTag);
        $this->fx->tag($ticketTag);
        $this->fx->tag($contactTag);

        $this->assertSame([$contactTag->id], $this->contact->tags()->pluck('tags.id')->all());
        $this->assertSame([$ticketTag->id], $this->ticket->tags()->pluck('tags.id')->all());
        $this->assertEquals($before?->updated_at, $this->contact->fresh()?->updated_at);
    }

    public function test_bot_nao_aplica_a_vigesima_primeira_etiqueta_do_contato(): void
    {
        $this->contact->tags()->attach(Tag::factory()->contato()->count(ContactTags::MAX_TAGS)->create()->pluck('id')->all());
        $extra = Tag::factory()->contato()->create();

        $this->fx->tag($extra);

        $this->assertSame(ContactTags::MAX_TAGS, $this->contact->tags()->count());
        $this->assertFalse($this->fx->hasTag($extra));
    }

    public function test_limite_de_etiquetas_do_contato_vai_para_o_log(): void
    {
        $this->contact->tags()->attach(Tag::factory()->contato()->count(ContactTags::MAX_TAGS)->create()->pluck('id')->all());
        $extra = Tag::factory()->contato()->create();
        Log::spy();

        $this->fx->tag($extra);

        Log::shouldHaveReceived('info')->once()->withArgs(fn (string $message, array $context): bool => $context === ['ticket_id' => $this->ticket->id, 'tag_id' => $extra->id]);
    }

    /** Como o `exclusive()` do bot: depois do limite a transação segue e o próximo efeito grava. */
    public function test_limite_dentro_de_transacao_nao_a_derruba(): void
    {
        $this->contact->tags()->attach(Tag::factory()->contato()->count(ContactTags::MAX_TAGS)->create()->pluck('id')->all());
        $ticketTag = Tag::factory()->create();

        DB::transaction(function () use ($ticketTag): void {
            $this->fx->tag(Tag::factory()->contato()->create());
            $this->fx->tag($ticketTag);
        });

        $this->assertSame([$ticketTag->id], $this->ticket->tags()->pluck('tags.id')->all());
    }

    /** Efeito opcional: sem o contato (não acontece, o FK impede) o fluxo do bot não pode quebrar. */
    public function test_etiqueta_do_contato_sem_contato_nao_lanca_excecao(): void
    {
        $tag = Tag::factory()->contato()->create();
        $ticket = $this->ticket;
        $ticket->contact_id = 999999;
        $fx = new LiveEffects($ticket);

        $fx->tag($tag);

        $this->assertFalse($fx->hasTag($tag));
    }

    public function test_has_tag_olha_onde_o_escopo_manda(): void
    {
        $contactTag = Tag::factory()->contato()->create();
        $ticketTag = Tag::factory()->create();

        $this->assertFalse($this->fx->hasTag($contactTag));
        $this->assertFalse($this->fx->hasTag($ticketTag));

        $this->contact->tags()->attach($contactTag);
        $this->ticket->tags()->attach($ticketTag);

        $this->assertTrue($this->fx->hasTag($contactTag));
        $this->assertTrue($this->fx->hasTag($ticketTag));
    }

    public function test_is_open_contact_name_returning_protocol(): void
    {
        $this->assertTrue($this->fx->isOpen(), 'sem horário cadastrado, está aberto');
        $this->assertSame('Maria', $this->fx->contactName());
        $this->assertFalse($this->fx->returning());
        $this->assertSame($this->ticket->protocol, $this->fx->protocol());

        Ticket::factory()->create(['contact_id' => $this->contact->id, 'channel_id' => $this->ticket->channel_id, 'status' => TicketStatus::ENCERRADO]);
        $this->assertTrue($this->fx->returning());

        $this->contact->update(['name' => null]);
        $this->assertSame('', (new LiveEffects($this->ticket->refresh()))->contactName());
    }
}
