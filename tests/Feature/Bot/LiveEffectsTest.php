<?php

namespace Tests\Feature\Bot;

use App\Actions\Contacts\ContactTags;
use App\Enums\ClosedReason;
use App\Enums\MessageOrigin;
use App\Enums\NoteOrigin;
use App\Enums\TicketStatus;
use App\Events\TicketQueued;
use App\Jobs\SendTicketMessageJob;
use App\Models\BotSession;
use App\Models\BusinessHour;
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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Mockery;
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

        // O Redis do CI é compartilhado entre processos e expira pelo relógio real, que o travelTo não move: a suíte usa cache em memória.
        config(['cache.default' => 'array']);
        Cache::forgetDriver();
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

    public function test_midia_que_nao_copia_para_o_disco_de_midia_vai_ao_log_e_nao_envia(): void
    {
        Storage::fake('local');
        Storage::fake('media');
        config(['media.disk' => 'media']);
        Storage::disk('local')->put('bot/catalogo.pdf', 'pdf');
        $media = Mockery::mock(Storage::disk('media'))->makePartial();
        // O Mockery guarda os argumentos da chamada: sem fechar aqui, o stream aberto trava o arquivo (Windows) e o `Storage::fake` do teste seguinte não recria `bot/catalogo.pdf`.
        $media->shouldReceive('writeStream')->andReturnUsing(function (string $key, $stream): bool {
            return is_resource($stream) && fclose($stream) && false;
        });
        Storage::set('media', $media);
        Log::spy();

        $this->fx->media('bot/catalogo.pdf', '');

        Log::shouldHaveReceived('warning')->with('Bot: não foi possível copiar o arquivo do bloco Enviar mídia', ['ticket' => $this->ticket->id, 'path' => 'bot/catalogo.pdf'])->once();
        $this->assertSame(0, Message::query()->where('ticket_id', $this->ticket->id)->count());
        Queue::assertNotPushed(SendTicketMessageJob::class);
    }

    public function test_exclusive_nao_roda_o_trabalho_de_sessao_que_ja_saiu_do_bot(): void
    {
        $session = BotSession::factory()->create(['ticket_id' => $this->ticket->id, 'state' => BotSession::TRANSFERRED]);
        $ran = false;

        $this->fx->exclusive($session, function () use (&$ran): void {
            $ran = true;
        });

        $this->assertFalse($ran);
        $this->assertSame(BotSession::TRANSFERRED, $session->fresh()?->state);
    }

    public function test_pessoa_escolhida_que_perde_o_ticket_para_outro_avisa_a_fila(): void
    {
        Event::fake([TicketQueued::class]);
        $agent = User::factory()->create(['active' => true]);
        $other = User::factory()->create(['active' => true]);
        app(UserActivity::class)->touch($agent);
        $this->ticket->update(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $other->id]);

        $this->assertNull($this->fx->enterQueue(null, $agent));

        $this->assertSame($other->id, $this->ticket->refresh()->assigned_user_id);
        Event::assertDispatched(TicketQueued::class);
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

    /** Três respostas humanas recentes no setor (ou em nenhum), cada uma depois de `$wait` segundos de espera. */
    private function replied(?Sector $sector, int $wait, int $count = 3): void
    {
        for ($i = 0; $i < $count; $i++) {
            $replied = now()->subMinutes(10);
            Ticket::factory()->create([
                'channel_id' => $this->ticket->channel_id,
                'contact_id' => $this->contact->id,
                'sector_id' => $sector?->id,
                'status' => TicketStatus::ENCERRADO,
                'first_wait_started_at' => $replied->copy()->subSeconds($wait),
                'first_human_reply_at' => $replied,
            ]);
        }
    }

    public function test_mediana_da_espera_fica_em_cache_por_60_segundos(): void
    {
        $sector = Sector::factory()->create();
        $this->replied($sector, 120);

        $this->assertSame(120, $this->fx->firstResponseMedian($sector));

        $this->replied($sector, 600, 5);
        $this->travel(59)->seconds();
        $this->assertSame(120, $this->fx->firstResponseMedian($sector), 'dentro dos 60 s vale o valor guardado');

        $this->travel(2)->seconds();
        $this->assertSame(600, $this->fx->firstResponseMedian($sector));
    }

    public function test_sem_dados_tambem_fica_em_cache(): void
    {
        $sector = Sector::factory()->create();
        $this->assertNull($this->fx->firstResponseMedian($sector));

        $this->replied($sector, 120);
        $this->assertNull($this->fx->firstResponseMedian($sector));

        $this->travel(61)->seconds();
        $this->assertSame(120, $this->fx->firstResponseMedian($sector));
    }

    /** @return array<string, array{string, int, bool}> hora local (faixas 8h–12h e 13h–18h), espera em segundos de expediente, atravessa? */
    public static function fechamento(): array
    {
        return [
            '17:55 com 10 min' => ['2026-12-14 17:55', 600, true],
            'antes do almoço' => ['2026-12-14 11:55', 600, true],
            'termina justo no fechamento' => ['2026-12-14 17:50', 600, false],
            'meio do expediente' => ['2026-12-14 14:00', 600, false],
        ];
    }

    #[DataProvider('fechamento')]
    public function test_closes_within_diz_se_a_espera_atravessa_o_fechamento(string $local, int $seconds, bool $expected): void
    {
        $this->travelTo(Carbon::parse($local, config()->string('app.display_timezone')));
        foreach (range(0, 6) as $weekday) {
            BusinessHour::create(['weekday' => $weekday, 'opens_at' => '08:00', 'closes_at' => '12:00']);
            BusinessHour::create(['weekday' => $weekday, 'opens_at' => '13:00', 'closes_at' => '18:00']);
        }

        $this->assertSame($expected, $this->fx->closesWithin($seconds));
    }

    public function test_setores_e_a_empresa_inteira_nao_dividem_o_cache(): void
    {
        $a = Sector::factory()->create();
        $b = Sector::factory()->create();
        $this->replied($a, 120);
        $this->replied($b, 600);

        $this->assertSame(120, $this->fx->firstResponseMedian($a));
        $this->assertSame(600, $this->fx->firstResponseMedian($b));
        $this->assertNotContains($this->fx->firstResponseMedian(null), [120, 600], 'todos os setores juntos têm a sua própria conta');
    }
}
