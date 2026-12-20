<?php

namespace Tests\Feature\Alertas;

use App\Enums\TicketStatus;
use App\Events\AlertsRead;
use App\Livewire\Alerts\Bell;
use App\Models\Channel;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\BackupRestored;
use App\Notifications\ChannelDown;
use App\Notifications\ChannelNumberChanged;
use App\Notifications\MessagesRecovered;
use App\Notifications\NewVersionAvailable;
use App\Notifications\SlaBreached;
use App\Notifications\SlaWarning;
use App\Notifications\UpdateFinished;
use Closure;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_column;
use function array_filter;
use function collect;
use function count;
use function range;
use function str_contains;
use function trim;

class BellTest extends TestCase
{
    use RefreshDatabase;

    public function test_sino_avisa_do_som_desligado_com_o_botao_e_a_regiao_de_leitura(): void
    {
        $this->actingAs(User::factory()->create());
        $screen = Livewire::test(Bell::class)->assertSee('Som desligado neste navegador');
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$screen->html(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($dom);

        $status = $xpath->query('//*[@id="alerts-audio-status"]')->item(0);
        $this->assertNotNull($status);
        $this->assertNotNull($xpath->query('//button[@id="alerts-audio-enable"]')->item(0));

        // O nome do botão não depende do morph: o aviso é anunciado por uma região fora dele, descrita por aria-describedby.
        $this->assertSame('alerts-audio-status', $xpath->query('//button[@aria-haspopup]')->item(0)->getAttribute('aria-describedby'));
        $this->assertSame('status', $status->getAttribute('role'));
        $this->assertSame('polite', $status->getAttribute('aria-live'));
        $this->assertSame('', trim($status->textContent));
        $this->assertSame(0, $xpath->query('ancestor::button', $status)->length);
    }

    /** @return array<string, array{bool, Closure(User): void, list<string>}> */
    public static function textosDosAlertas(): array
    {
        return [
            'versão nova mostra o número e não o alerta genérico' => [true, fn (User $u) => $u->notify(new NewVersionAvailable('0.2.0')), ['Versão 0.2.0 disponível', 'Configuração > Sistema']],
            'fim da atualização mostra os três estados' => [true, function (User $u): void {
                foreach (['concluida', 'revertida', 'falhou'] as $state) {
                    $u->notify(new UpdateFinished($state, '0.2.0', 1));
                }
            }, ['Sistema atualizado para 0.2.0', 'Atualização para 0.2.0 desfeita', 'Atualização para 0.2.0 falhou', 'Configuração > Sistema']],
            'recuperação de mensagens e importação' => [false, function (User $u): void {
                $canal = Channel::factory()->create(['name' => 'Comercial']);
                $u->notify(new MessagesRecovered($canal, 3, 1));
                $u->notify(new MessagesRecovered($canal, 12, 4, 'imported'));
            }, ['Mensagens recuperadas', 'Comercial: 3 mensagens em 1 conversa', 'Histórico importado', 'Comercial: 12 mensagens em 4 conversas']],
            'importação limitada' => [false, fn (User $u) => $u->notify(new MessagesRecovered(Channel::factory()->create(['name' => 'Comercial']), 15000, 900, 'imported', 2, 15000)), ['limitada a 15.000 mensagens']],
            'troca de número do canal' => [false, fn (User $u) => $u->notify(new ChannelNumberChanged(Channel::factory()->create(['name' => 'Número 2']))), ['Número do WhatsApp mudou', 'Número 2']],
            'banco restaurado' => [true, fn (User $u) => $u->notify(new BackupRestored), ['Banco restaurado', 'Configuração > Backup']],
        ];
    }

    /**
     * @param  Closure(User): void  $notify
     * @param  list<string>  $textos
     */
    #[DataProvider('textosDosAlertas')]
    public function test_o_sino_mostra_o_texto_de_cada_alerta(bool $admin, Closure $notify, array $textos): void
    {
        $eu = $admin ? User::factory()->admin()->create() : User::factory()->create();
        $notify($eu);

        $this->actingAs($eu);

        $tela = Livewire::test(Bell::class);
        foreach ($textos as $texto) {
            $tela->assertSee($texto);
        }
    }

    public function test_lista_so_as_do_usuario_logado_e_conta_as_nao_lidas(): void
    {
        $eu = User::factory()->create();
        $outro = User::factory()->create();
        $ticket = Ticket::factory()->create(['protocol' => '2026-000142']);
        $eu->notify(new SlaBreached($ticket));
        $eu->notify(new ChannelDown($ticket->channel));
        $outro->notify(new SlaBreached($ticket));

        $this->actingAs($eu);

        Livewire::test(Bell::class)
            ->assertSee('SLA estourado')
            ->assertSee('2026-000142')
            ->assertSee('WhatsApp desconectado')
            ->assertViewHas('unread', 2);
    }

    public function test_novos_do_cabecalho_conta_os_itens_da_lista_com_ponto_e_o_selo_o_total(): void
    {
        $eu = User::factory()->create();
        $canal = Channel::factory()->create();
        foreach (range(1, 25) as $i) {
            $eu->notify(new ChannelDown($canal));
        }
        $this->actingAs($eu);

        Livewire::test(Bell::class)->assertViewHas('unread', 25)->assertViewHas('listedUnread', 20)->assertSee('20 novos');
    }

    public function test_novos_do_cabecalho_conta_sla_repetido_do_mesmo_ticket_uma_vez(): void
    {
        $eu = User::factory()->create();
        $ticket = Ticket::factory()->create();
        $eu->notify(new SlaWarning($ticket));
        $eu->notify(new SlaBreached($ticket));
        $this->actingAs($eu);

        Livewire::test(Bell::class)->assertViewHas('listedUnread', 1)->assertSee('1 novo');
    }

    public function test_alerta_de_sla_ja_lido_com_irmao_nao_lido_avisa_e_com_tudo_lido_nao(): void
    {
        $eu = User::factory()->create();
        $ticket = Ticket::factory()->create();
        $eu->notify(new SlaWarning($ticket));
        $eu->notify(new SlaBreached($ticket));
        [$first, $second] = $eu->unreadNotifications()->get()->all();
        $first->markAsRead();
        $this->actingAs($eu);
        Event::fake([AlertsRead::class]);

        // A lista velha ainda mostrava o já lido; o irmão do mesmo ticket muda ao ler, então as outras abas releem.
        Livewire::test(Bell::class)->call('open', $first->id);
        Event::assertDispatchedTimes(AlertsRead::class, 1);
        $this->assertNotNull($second->fresh()->read_at);

        Livewire::test(Bell::class)->call('open', $first->id);
        Event::assertDispatchedTimes(AlertsRead::class, 1);
    }

    public function test_marcar_todas_zera_o_contador(): void
    {
        $eu = User::factory()->create();
        $ticket = Ticket::factory()->create();
        $eu->notify(new SlaBreached($ticket));
        $eu->notify(new ChannelDown($ticket->channel));

        $this->actingAs($eu);

        Livewire::test(Bell::class)->call('markAllRead')->assertViewHas('unread', 0);
    }

    public function test_marcar_como_lido_avisa_as_outras_abas_do_usuario(): void
    {
        $eu = User::factory()->create();
        $channel = Channel::factory()->create();
        $eu->notify(new ChannelDown($channel));
        $this->actingAs($eu);
        Event::fake([AlertsRead::class]);

        Livewire::test(Bell::class)->call('markAllRead');
        Event::assertDispatchedTimes(AlertsRead::class, 1);
        Event::assertDispatched(AlertsRead::class, fn (AlertsRead $e) => $e->userId === $eu->id);

        // Sem nenhum não lido, nada mudou e nenhuma outra aba precisa reler.
        Livewire::test(Bell::class)->call('markAllRead')->call('seenWhileOpen');
        Event::assertDispatchedTimes(AlertsRead::class, 1);

        $eu->notify(new ChannelDown($channel));
        Livewire::test(Bell::class)->call('seenWhileOpen');
        Event::assertDispatchedTimes(AlertsRead::class, 2);
    }

    public function test_ler_um_alerta_so_avisa_as_outras_abas(): void
    {
        $eu = User::factory()->create();
        $channel = Channel::factory()->create();
        $eu->notify(new ChannelDown($channel));
        $eu->notify(new ChannelDown($channel));
        [$a, $b] = $eu->unreadNotifications()->get()->all();
        $this->actingAs($eu);
        Event::fake([AlertsRead::class]);

        Livewire::test(Bell::class)->call('open', $a->id);
        Event::assertDispatchedTimes(AlertsRead::class, 1);

        // Já lido: nada mudou, ninguém precisa reler.
        Livewire::test(Bell::class)->call('open', $a->id);
        Event::assertDispatchedTimes(AlertsRead::class, 1);
        $this->assertNull($b->fresh()?->read_at);
    }

    public function test_aviso_de_leitura_nao_volta_para_a_aba_que_marcou(): void
    {
        // O Livewire manda o `X-Socket-ID` do Echo em cada request: o evento o guarda e o broadcast pula essa aba.
        request()->headers->set('X-Socket-ID', '123.456');

        $this->assertSame('123.456', (new AlertsRead(1))->socket);
    }

    public function test_sino_ouve_o_aviso_de_leitura_das_outras_abas(): void
    {
        $eu = User::factory()->create();
        $this->actingAs($eu);

        $screen = Livewire::test(Bell::class);

        $this->assertContains('echo-private:users.'.$eu->id.',.alerts.read', $screen->effects['listeners']);
        $this->assertArrayHasKey('html', $screen->dispatch('echo-private:users.'.$eu->id.',.alerts.read')->effects);
    }

    public function test_notificacao_com_mais_de_7_dias_nao_aparece(): void
    {
        $eu = User::factory()->create();
        $eu->notify(new SlaBreached(Ticket::factory()->create()));
        $eu->notifications()->update(['created_at' => now()->subDays(8)]);

        $this->actingAs($eu);

        Livewire::test(Bell::class)->assertDontSee('SLA estourado');
    }

    public function test_o_menu_mostra_o_sino(): void
    {
        $this->actingAs(User::factory()->create())->get(route('inbox'))->assertOk()->assertSeeLivewire('alerts.bell');
    }

    public function test_clicar_no_alerta_de_sla_marca_como_lido_e_abre_o_ticket(): void
    {
        $eu = User::factory()->admin()->create();
        $ticket = Ticket::factory()->create(['protocol' => '2026-000777']);
        $eu->notify(new SlaBreached($ticket));
        $id = $eu->notifications()->firstOrFail()->id;

        $this->actingAs($eu);

        Livewire::test(Bell::class)->call('open', $id)->assertRedirect(route('inbox', ['ticket' => $ticket->id]));
        $this->assertNotNull($eu->notifications()->firstOrFail()->read_at);
    }

    public function test_alerta_sem_ticket_so_marca_como_lido(): void
    {
        $eu = User::factory()->create();
        $eu->notify(new ChannelDown(Channel::factory()->create()));
        $id = $eu->notifications()->firstOrFail()->id;

        $this->actingAs($eu);

        Livewire::test(Bell::class)->call('open', $id)->assertNoRedirect();
        $this->assertNotNull($eu->notifications()->firstOrFail()->read_at);
    }

    public function test_ticket_que_o_usuario_nao_ve_mais_nao_ganha_link(): void
    {
        $atendente = User::factory()->create();
        $ticket = Ticket::factory()->create(['sector_id' => Sector::factory()->create()->id, 'status' => TicketStatus::EM_ATENDIMENTO]);
        $atendente->notify(new SlaBreached($ticket));
        $id = $atendente->notifications()->firstOrFail()->id;

        $this->actingAs($atendente);

        Livewire::test(Bell::class)->call('open', $id)->assertNoRedirect();
        $this->assertNotNull($atendente->notifications()->firstOrFail()->read_at);
    }

    public function test_abrir_alerta_de_outro_usuario_nao_marca_nada(): void
    {
        $dono = User::factory()->create();
        $outro = User::factory()->admin()->create();
        $dono->notify(new SlaBreached(Ticket::factory()->create()));
        $id = $dono->notifications()->firstOrFail()->id;

        $this->actingAs($outro);

        Livewire::test(Bell::class)->call('open', $id)->assertNoRedirect();
        $this->assertNull($dono->notifications()->firstOrFail()->read_at);
    }

    /** Cria o alerta já com a hora dele, para a ordem da lista ser a do teste. */
    private function notifyAt(User $user, object $notification, string $at): void
    {
        $user->notify($notification);
        $user->notifications()->latest('id')->first()?->forceFill(['created_at' => $at])->save();
    }

    public function test_aviso_e_estouro_do_mesmo_ticket_viram_um_alerta_so(): void
    {
        $eu = User::factory()->admin()->create();
        $canal = Channel::factory()->create();
        $ticket = Ticket::factory()->create(['protocol' => '2026-000500', 'channel_id' => $canal->id]);
        $outro = Ticket::factory()->create(['protocol' => '2026-000501', 'channel_id' => $canal->id]);
        $this->notifyAt($eu, new SlaWarning($ticket), now()->subMinutes(10)->toDateTimeString());
        $this->notifyAt($eu, new SlaBreached($ticket), now()->subMinutes(5)->toDateTimeString());
        $this->notifyAt($eu, new SlaWarning($outro), now()->subMinutes(1)->toDateTimeString());

        $this->actingAs($eu);

        $screen = Livewire::test(Bell::class);

        $screen->assertSee('SLA estourado')->assertSee('2026-000501')->assertViewHas('unread', 2);
        $this->assertCount(2, $screen->viewData('items'));
        $this->assertSame(['SLA perto de estourar', 'SLA estourado'], array_column($screen->viewData('items'), 'title'));
    }

    public function test_ciclos_repetidos_do_mesmo_ticket_mostram_so_o_mais_recente(): void
    {
        $eu = User::factory()->admin()->create();
        $ticket = Ticket::factory()->create();
        foreach ([3, 2, 1] as $days) {
            $this->notifyAt($eu, new SlaBreached($ticket), now()->subDays($days)->toDateTimeString());
        }

        $this->actingAs($eu);

        $screen = Livewire::test(Bell::class);

        $this->assertCount(1, $screen->viewData('items'));
        $screen->assertViewHas('unread', 1);
    }

    public function test_marcar_um_sla_como_lido_limpa_os_do_mesmo_ticket(): void
    {
        $eu = User::factory()->admin()->create();
        $ticket = Ticket::factory()->create();
        $this->notifyAt($eu, new SlaWarning($ticket), now()->subMinutes(10)->toDateTimeString());
        $this->notifyAt($eu, new SlaBreached($ticket), now()->subMinutes(5)->toDateTimeString());
        $latest = $eu->notifications()->orderByDesc('created_at')->firstOrFail()->id;

        $this->actingAs($eu);

        Livewire::test(Bell::class)->call('open', $latest)->assertRedirect(route('inbox', ['ticket' => $ticket->id]));
        $this->assertSame(0, $eu->unreadNotifications()->count());
    }

    public function test_alertas_que_nao_sao_de_sla_nao_sao_juntados(): void
    {
        $eu = User::factory()->create();
        $canal = Channel::factory()->create();
        $this->notifyAt($eu, new ChannelDown($canal), now()->subMinutes(10)->toDateTimeString());
        $this->notifyAt($eu, new ChannelDown($canal), now()->subMinutes(5)->toDateTimeString());

        $this->actingAs($eu);

        $this->assertCount(2, Livewire::test(Bell::class)->viewData('items'));
    }

    public function test_o_selo_conta_um_por_ticket_mesmo_com_o_alerta_antigo_fora_da_janela(): void
    {
        $eu = User::factory()->admin()->create();
        $ticket = Ticket::factory()->create();
        $this->notifyAt($eu, new SlaBreached($ticket), now()->subDays(10)->toDateTimeString());
        $this->notifyAt($eu, new SlaBreached($ticket), now()->subMinutes(5)->toDateTimeString());
        $this->notifyAt($eu, new ChannelDown($ticket->channel), now()->subMinutes(2)->toDateTimeString());

        $this->actingAs($eu);

        $screen = Livewire::test(Bell::class);

        $this->assertCount(2, $screen->viewData('items'));
        $screen->assertViewHas('unread', 2);
    }

    public function test_depois_de_3_s_aberto_zera_o_contador_e_mantem_o_destaque_dos_que_eram_novos(): void
    {
        $eu = User::factory()->create();
        $eu->notify(new ChannelDown(Channel::factory()->create()));
        $id = $eu->notifications()->firstOrFail()->id;

        $this->actingAs($eu);

        $screen = Livewire::test(Bell::class)->call('seenWhileOpen')->assertViewHas('unread', 0)->assertSet('held', [$id]);

        $this->assertNotNull($eu->notifications()->firstOrFail()->read_at);
        $this->assertTrue($screen->viewData('items')[0]['unread']);
    }

    public function test_ao_fechar_o_destaque_some(): void
    {
        $eu = User::factory()->create();
        $eu->notify(new ChannelDown(Channel::factory()->create()));

        $this->actingAs($eu);

        $screen = Livewire::test(Bell::class)->call('seenWhileOpen')->call('releaseHeld')->assertSet('held', []);

        $this->assertFalse($screen->viewData('items')[0]['unread']);
    }

    public function test_ver_o_sino_nao_mexe_nos_alertas_de_outro_usuario(): void
    {
        $eu = User::factory()->create();
        $outro = User::factory()->create();
        $outro->notify(new ChannelDown(Channel::factory()->create()));

        $this->actingAs($eu);

        Livewire::test(Bell::class)->call('seenWhileOpen')->assertSet('held', []);

        $this->assertNull($outro->notifications()->firstOrFail()->read_at);
    }

    /** @return array<string, array{array<string, string>, string}> */
    public static function alertasPorTipo(): array
    {
        return [
            'atribuído' => [['kind' => 'assigned'], 'Ticket atribuído a você'],
            'menção' => [['kind' => 'mention'], 'Mencionou você numa nota'],
            'backup atrasado' => [['kind' => 'backup', 'state' => 'stale'], 'Backup do banco atrasado'],
            'backup que não rodou' => [['kind' => 'backup', 'state' => 'skipped'], 'Backup diário não rodou'],
            'tipo desconhecido' => [['kind' => 'novo-tipo'], 'Alerta'],
            'sem tipo' => [[], 'Alerta'],
            'WhatsApp voltou' => [['kind' => 'connection', 'state' => 'up'], 'WhatsApp voltou'],
            'importação' => [['kind' => 'recovery', 'state' => 'imported'], 'Histórico importado'],
            'recuperação' => [['kind' => 'recovery', 'state' => 'done'], 'Mensagens recuperadas'],
        ];
    }

    /** @param  array<string, string>  $data */
    #[DataProvider('alertasPorTipo')]
    public function test_cada_tipo_de_alerta_mostra_o_titulo(array $data, string $title): void
    {
        $eu = User::factory()->create();
        $eu->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'teste', 'data' => $data]);

        $this->actingAs($eu);

        Livewire::test(Bell::class)->assertViewHas('items', function (array $items) use ($title): bool {
            return count($items) === 1 && $items[0]['title'] === $title;
        });
    }

    public function test_sem_usuario_o_sino_fica_vazio_e_nao_marca_nada(): void
    {
        Event::fake([AlertsRead::class]);

        Livewire::test(Bell::class)
            ->call('seenWhileOpen')
            ->assertSet('held', [])
            ->assertViewHas('items', [])
            ->assertViewHas('unread', 0);

        Event::assertNotDispatched(AlertsRead::class);
    }

    public function test_alerta_que_chega_com_o_sino_vigiado_avisa_o_navegador_e_entra_no_destaque(): void
    {
        $eu = User::factory()->create();
        $canal = Channel::factory()->create();
        $eu->notify(new ChannelDown($canal));
        $this->actingAs($eu);

        $screen = Livewire::test(Bell::class)->call('received')->assertNotDispatched('bell-new-while-open');
        $screen->call('seenWhileOpen')->call('received')->assertDispatched('bell-new-while-open');

        $eu->notify(new ChannelDown($canal));
        $novo = $eu->unreadNotifications()->firstOrFail()->id;
        $screen->call('seenWhileOpen')->assertViewHas('unread', 0);

        $this->assertContains($novo, $screen->get('held'));
        $this->assertCount(2, $screen->get('held'));
        $screen->call('releaseHeld')->call('received')->assertNotDispatched('bell-new-while-open');
    }

    /** @return array<string, array{array<string, string>, array{string, string, string, string}}> */
    public static function itensCompletos(): array
    {
        return [
            'desconhecido' => [['kind' => 'novo-tipo'], ['bell', 'accent', 'Alerta', '']],
            'WhatsApp voltou' => [['kind' => 'connection', 'state' => 'up', 'channel_name' => 'Loja'], ['check-circle', 'accent', 'WhatsApp voltou', 'Loja']],
            'versão nova sem o número não derruba o sino' => [['kind' => 'update', 'state' => 'available'], ['arrow-up-circle', 'accent', 'Versão  disponível', 'Veja Configuração > Sistema']],
            'WhatsApp voltou sem nome' => [['kind' => 'connection', 'state' => 'up'], ['check-circle', 'accent', 'WhatsApp voltou', 'WhatsApp']],
        ];
    }

    /**
     * @param  array<string, string>  $data
     * @param  array{string, string, string, string}  $expected
     */
    #[DataProvider('itensCompletos')]
    public function test_o_item_traz_icone_tom_titulo_e_detalhe(array $data, array $expected): void
    {
        $eu = User::factory()->create();
        $eu->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'teste', 'data' => $data]);
        $this->actingAs($eu);

        $item = Livewire::test(Bell::class)->viewData('items')[0];

        $this->assertSame($expected, [$item['icon'], $item['tone'], $item['title'], $item['detail']]);
    }

    public function test_o_item_traz_a_hora_do_alerta(): void
    {
        $this->freezeSecond();
        $eu = User::factory()->create();
        $this->notifyAt($eu, new ChannelDown(Channel::factory()->create()), now()->subMinutes(5)->toDateTimeString());
        $this->actingAs($eu);

        $item = Livewire::test(Bell::class)->viewData('items')[0];

        $this->assertSame(now()->subMinutes(5)->diffForHumans(), $item['time']);
        $this->assertSame(now()->subMinutes(5)->toIso8601String(), $item['at']);
    }

    public function test_alerta_de_ticket_mostra_o_protocolo_ou_o_numero_do_ticket(): void
    {
        $eu = User::factory()->admin()->create();
        $comProtocolo = Ticket::factory()->create(['protocol' => '2026-000321']);
        $semProtocolo = Ticket::factory()->create(['channel_id' => $comProtocolo->channel_id]);
        DB::table('tickets')->where('id', $semProtocolo->id)->update(['protocol' => null]);
        $this->notifyAt($eu, new SlaBreached($comProtocolo), now()->subMinutes(2)->toDateTimeString());
        $this->notifyAt($eu, new SlaBreached($semProtocolo), now()->subMinutes(1)->toDateTimeString());
        $this->actingAs($eu);

        $items = Livewire::test(Bell::class)->viewData('items');

        $this->assertSame(['Ticket #'.$semProtocolo->id, 'Ticket 2026-000321'], array_column($items, 'detail'));
    }

    public function test_ouve_as_notificacoes_do_proprio_usuario(): void
    {
        $eu = User::factory()->create();
        $this->actingAs($eu);

        $listeners = Livewire::test(Bell::class)->effects['listeners'];

        $this->assertContains('echo-private:users.'.$eu->id.',.Illuminate\Notifications\Events\BroadcastNotificationCreated', $listeners);
    }

    public function test_sem_usuario_abrir_e_marcar_todas_nao_fazem_nada(): void
    {
        Event::fake([AlertsRead::class]);

        Livewire::test(Bell::class)->call('open', (string) Str::uuid())->assertNoRedirect()->call('markAllRead')->assertViewHas('listedUnread', 0);

        Event::assertNotDispatched(AlertsRead::class);
    }

    public function test_o_clique_abre_a_conversa_navegando_sem_recarregar(): void
    {
        $eu = User::factory()->admin()->create();
        $eu->notify(new SlaBreached(Ticket::factory()->create()));
        $this->actingAs($eu);

        $screen = Livewire::test(Bell::class)->call('open', $eu->notifications()->firstOrFail()->id);

        $this->assertTrue($screen->effects['redirectUsingNavigate']);
    }

    public function test_alerta_de_sla_sem_ticket_nao_e_juntado_nem_abre_ticket_de_id_1(): void
    {
        $eu = User::factory()->admin()->create();
        Ticket::factory()->create(['id' => 1]);
        foreach (['sla_breached', 'sla_warn'] as $kind) {
            $eu->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'teste', 'data' => ['kind' => $kind]]);
        }
        $this->actingAs($eu);
        DB::enableQueryLog();

        $screen = Livewire::test(Bell::class);
        $this->assertCount(2, $screen->viewData('items'));
        $screen->assertViewHas('unread', 2);

        DB::flushQueryLog();
        $screen->call('open', $eu->notifications()->firstOrFail()->id)->assertNoRedirect();
        $this->assertSame([], array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $q): bool => str_contains($q, 'from "tickets"')));
    }

    public function test_so_o_lido_nao_entra_no_novos_do_cabecalho(): void
    {
        $eu = User::factory()->create();
        $canal = Channel::factory()->create();
        $eu->notify(new ChannelDown($canal));
        $eu->notify(new ChannelDown($canal));
        $eu->unreadNotifications()->firstOrFail()->markAsRead();
        $this->actingAs($eu);

        $screen = Livewire::test(Bell::class);

        $screen->assertViewHas('listedUnread', 1)->assertViewHas('unread', 1);
        $this->assertSame([true, false], collect($screen->viewData('items'))->pluck('unread')->sort()->reverse()->values()->all());
    }

    public function test_o_destaque_so_vale_para_o_que_o_sino_guardou(): void
    {
        $eu = User::factory()->create();
        $canal = Channel::factory()->create();
        $eu->notify(new ChannelDown($canal));
        $this->actingAs($eu);
        $screen = Livewire::test(Bell::class)->call('seenWhileOpen');

        // Outro alerta chega já lido por fora do sino: não está guardado, então não ganha ponto.
        $eu->notify(new ChannelDown($canal));
        $eu->unreadNotifications()->update(['read_at' => now()]);

        $screen->call('$refresh')->assertViewHas('listedUnread', 1);
    }

    public function test_abrir_um_alerta_de_sla_sozinho_avisa_as_outras_abas(): void
    {
        $eu = User::factory()->admin()->create();
        $eu->notify(new SlaBreached(Ticket::factory()->create()));
        $this->actingAs($eu);
        Event::fake([AlertsRead::class]);

        Livewire::test(Bell::class)->call('open', $eu->notifications()->firstOrFail()->id);

        Event::assertDispatchedTimes(AlertsRead::class, 1);
    }
}
