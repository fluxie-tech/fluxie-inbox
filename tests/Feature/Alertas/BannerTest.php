<?php

namespace Tests\Feature\Alertas;

use App\Enums\ChannelStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Alerts\Banner;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Alerts\AlertRecipients;
use App\Support\SidebarState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BannerTest extends TestCase
{
    use RefreshDatabase;

    public function test_canal_caido_aparece_em_toda_tela_para_qualquer_papel(): void
    {
        Channel::factory()->create(['name' => 'Loja Centro', 'status' => ChannelStatus::FAILED]);

        foreach ([UserRole::ATENDENTE, UserRole::SUPERVISOR, UserRole::ADMIN] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));

            foreach (['inbox', 'contatos', 'historico', 'profile.edit'] as $rota) {
                $this->get(route($rota))->assertOk()->assertSee('WhatsApp desconectado')->assertSee('Loja Centro')->assertSee('role="alert"', false);
            }
        }
    }

    public function test_some_quando_o_canal_volta_e_a_regiao_de_alerta_continua_na_pagina(): void
    {
        $canal = Channel::factory()->create(['status' => ChannelStatus::FAILED]);
        $this->actingAs(User::factory()->create());

        Livewire::test(Banner::class)->assertSee('WhatsApp desconectado');

        $canal->update(['status' => ChannelStatus::WORKING]);

        Livewire::test(Banner::class)->assertDontSee('WhatsApp desconectado')->assertSee('role="alert"', false);
    }

    public function test_vindo_do_evento_de_volta_mostra_a_confirmacao_e_ela_pode_ser_dispensada(): void
    {
        $canal = Channel::factory()->create(['name' => 'Loja Centro', 'status' => ChannelStatus::WORKING]);
        $this->actingAs(User::factory()->create());

        Livewire::test(Banner::class)
            ->call('onChannelStatus', ['channel_id' => $canal->id, 'status' => 'WORKING'])
            ->assertSee('WhatsApp voltou')
            ->assertSee('Loja Centro')
            ->call('dismissRecovered')
            ->assertDontSee('WhatsApp voltou');
    }

    public function test_sla_estourado_aparece_para_quem_ve_o_ticket_sem_texto_de_cliente(): void
    {
        $contato = Contact::factory()->create(['name' => 'Cliente Secreto']);
        $dono = User::factory()->create();
        $outro = User::factory()->create();
        Ticket::factory()->create([
            'contact_id' => $contato->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $dono->id,
            'waiting_since' => now()->subHour(),
            'sla_due_at' => now()->subMinutes(5),
        ]);

        $this->actingAs($dono);
        Livewire::test(Banner::class)->assertSee('SLA estourado')->assertDontSee('Cliente Secreto');

        $this->actingAs($outro);
        Livewire::test(Banner::class)->assertDontSee('SLA estourado');
    }

    /** @return array<string, array{UserRole}> */
    public static function papeis(): array
    {
        return ['atendente' => [UserRole::ATENDENTE], 'supervisor' => [UserRole::SUPERVISOR], 'admin' => [UserRole::ADMIN]];
    }

    #[DataProvider('papeis')]
    public function test_publica_o_canal_caido_para_o_sino_em_qualquer_papel_e_zera_quando_volta(UserRole $papel): void
    {
        $canal = Channel::factory()->create(['name' => 'Loja Centro', 'status' => ChannelStatus::FAILED]);
        $this->actingAs(User::factory()->create(['role' => $papel]));

        // A assinatura é a ocorrência da queda (canal e down_since): o toast que fica conta o "fechar" por ela.
        $assinatura = $canal->id.'@'.($canal->fresh()->down_since?->timestamp ?? 0);
        Livewire::test(Banner::class)->assertViewHas('alertState', ['down' => ['Loja Centro'], 'breached' => 0, 'signature' => $assinatura]);

        $canal->update(['status' => ChannelStatus::WORKING]);

        Livewire::test(Banner::class)->assertViewHas('alertState', ['down' => [], 'breached' => 0, 'signature' => '']);
    }

    public function test_a_assinatura_da_queda_muda_quando_o_mesmo_canal_cai_de_novo(): void
    {
        $this->actingAs(User::factory()->create());
        $canal = Channel::factory()->create(['status' => ChannelStatus::FAILED, 'down_since' => now()->subHour(), 'down_alerted_at' => now()]);
        $primeira = Livewire::test(Banner::class)->viewData('alertState')['signature'];

        $canal->update(['down_since' => now()->subMinute()]);
        $segunda = Livewire::test(Banner::class)->viewData('alertState')['signature'];

        $this->assertNotSame($primeira, $segunda);
    }

    public function test_publica_so_os_estourados_que_a_pessoa_recebe(): void
    {
        $dono = User::factory()->create();
        $outro = User::factory()->create();
        $this->estourar($dono);

        $this->actingAs($dono);
        Livewire::test(Banner::class)->assertViewHas('alertState', ['down' => [], 'breached' => 1, 'signature' => '']);

        $this->actingAs($outro);
        Livewire::test(Banner::class)->assertViewHas('alertState', ['down' => [], 'breached' => 0, 'signature' => '']);
    }

    public function test_faixa_mantem_os_atributos_que_o_js_le(): void
    {
        $dono = User::factory()->create();
        Ticket::factory()->create([
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $dono->id,
            'waiting_since' => now()->subHour(),
            'sla_due_at' => now()->subMinutes(5),
        ]);

        $this->actingAs($dono);
        Livewire::test(Banner::class)->assertSeeHtml('data-alert="sla-breached"')->assertSeeHtml('data-dismiss="sla"')->assertSeeHtml('data-signature="1"');
    }

    public function test_faixa_conta_so_os_estourados_que_tocam(): void
    {
        $dono = User::factory()->create();
        $base = ['channel_id' => Channel::factory()->create()->id, 'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $dono->id, 'waiting_since' => now()->subHour(), 'sla_due_at' => now()->subMinutes(5)];
        Ticket::factory()->create($base);
        $mudo = Ticket::factory()->create($base + ['sla_alarm_muted_at' => now()]);

        $this->actingAs($dono);
        Livewire::test(Banner::class)->assertSee('SLA estourado: 1');

        Ticket::query()->update(['sla_alarm_muted_at' => now()]);
        Livewire::test(Banner::class)->assertDontSee('data-alert="sla-breached"', false);
        $this->assertNotNull($mudo->fresh()?->sla_alarm_muted_at);
    }

    public function test_vencido_sem_aviso_gravado_conta_na_faixa_e_na_barra_lateral(): void
    {
        $dono = User::factory()->create();
        Ticket::factory()->create([
            'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $dono->id,
            'waiting_since' => now()->subHour(), 'sla_warn_at' => null, 'sla_due_at' => now()->subMinutes(5),
        ]);

        $this->assertSame(1, app(AlertRecipients::class)->breachedFor($dono)->count());
        $this->assertSame(1, app(SidebarState::class)->counts($dono)['breached']);
    }

    public function test_pendente_vencido_nao_conta_na_faixa_nem_na_barra_lateral(): void
    {
        $dono = User::factory()->create();
        Ticket::factory()->create([
            'status' => TicketStatus::PENDENTE, 'assigned_user_id' => $dono->id,
            'waiting_since' => now()->subHour(), 'sla_due_at' => now()->subMinutes(5),
        ]);

        $this->assertSame(0, app(AlertRecipients::class)->breachedFor($dono)->count());
        $this->assertSame(0, app(SidebarState::class)->counts($dono)['breached']);
    }

    public function test_selo_do_menu_nao_conta_o_silenciado(): void
    {
        $dono = User::factory()->create();
        $base = ['channel_id' => Channel::factory()->create()->id, 'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $dono->id, 'waiting_since' => now()->subHour(), 'sla_due_at' => now()->subMinutes(5)];
        Ticket::factory()->create($base);
        Ticket::factory()->create($base + ['sla_alarm_muted_at' => now()]);

        $contagem = app(AlertRecipients::class)->breachedFor($dono)->count();

        $this->assertSame(1, app(SidebarState::class)->counts($dono)['breached']);
        $this->assertSame($contagem, app(SidebarState::class)->counts($dono)['breached']);
    }

    public function test_selo_do_atendente_segue_a_regra_da_faixa(): void
    {
        $setor = Sector::factory()->create();
        $atendente = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $atendente->sectors()->attach($setor);
        $outro = User::factory()->create();
        Ticket::factory()->create([
            'channel_id' => Channel::factory()->create()->id,
            'sector_id' => $setor->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $outro->id,
            'waiting_since' => now()->subHour(),
            'sla_due_at' => now()->subMinutes(5),
        ]);

        $this->assertSame(0, app(SidebarState::class)->counts($atendente)['breached']);
    }

    public function test_silenciar_grava_so_15_min_ou_1_h_e_avisa_o_navegador(): void
    {
        Channel::factory()->create(['status' => ChannelStatus::FAILED]);
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(Banner::class)->call('mute', 5);
        $this->assertFalse($user->fresh()->alertSettings()->criticalMuted());

        Livewire::test(Banner::class)->call('mute', 15)->assertDispatched('alert-settings-updated');
        $this->assertTrue($user->fresh()->alertSettings()->criticalMuted());
        $this->assertLessThanOrEqual(15, (int) now()->diffInMinutes($user->fresh()->alertSettings()->muteCriticalUntil, true) + 1);

        // O painel do sino pede o mesmo silêncio por evento.
        $user->forceFill(['alert_settings' => null])->save();
        Livewire::test(Banner::class)->dispatch('mute-critical', minutes: 60)->assertDispatched('alert-settings-updated');
        $this->assertTrue($user->fresh()->alertSettings()->criticalMuted());
    }

    public function test_sla_segue_a_regra_dos_destinatarios_e_nao_a_visibilidade_do_ticket(): void
    {
        $setor = Sector::factory()->create();
        $eu = User::factory()->create();
        $eu->sectors()->attach($setor);
        $colega = User::factory()->create();
        $colega->sectors()->attach($setor);
        $supervisor = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $estourado = (['sector_id' => $setor->id, 'status' => TicketStatus::EM_ATENDIMENTO, 'waiting_since' => now()->subHour(), 'sla_due_at' => now()->subMinutes(5)]);
        $doColega = Ticket::factory()->create([...$estourado, 'assigned_user_id' => $colega->id]);

        $this->actingAs($eu);
        Livewire::test(Banner::class)->assertDontSee('SLA estourado');

        $this->actingAs($supervisor);
        Livewire::test(Banner::class)->assertSee('SLA estourado');

        $doColega->update(['assigned_user_id' => null, 'status' => TicketStatus::AGUARDANDO]);
        $this->actingAs($eu);
        Livewire::test(Banner::class)->assertSee('SLA estourado');
    }

    private function estourar(User $dono): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => (Channel::query()->first() ?? Channel::factory()->create(['status' => ChannelStatus::WORKING]))->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $dono->id,
            'waiting_since' => now()->subHour(),
            'sla_due_at' => now()->subMinutes(5),
        ]);
    }

    public function test_ticket_updated_que_nao_muda_o_numero_nao_redesenha(): void
    {
        $dono = User::factory()->create();
        $this->estourar($dono);
        $this->actingAs($dono);

        $screen = Livewire::test(Banner::class)->assertSee('SLA estourado: 1')
            ->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => 999]);

        $this->assertArrayNotHasKey('html', $screen->effects);
    }

    public function test_ticket_updated_que_muda_o_numero_redesenha(): void
    {
        $dono = User::factory()->create();
        $this->estourar($dono);
        $this->actingAs($dono);
        $screen = Livewire::test(Banner::class)->assertSee('SLA estourado: 1');

        $this->estourar($dono);
        $screen->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => 999]);

        $this->assertArrayHasKey('html', $screen->effects);
        $screen->assertSee('SLA estourado: 2');
    }

    public function test_alerts_refresh_e_channel_status_redesenham_com_o_numero_igual(): void
    {
        $dono = User::factory()->create();
        $this->estourar($dono);
        $canal = Channel::query()->firstOrFail();
        $this->actingAs($dono);
        $screen = Livewire::test(Banner::class);

        $screen->dispatch('alerts-refresh');
        $this->assertArrayHasKey('html', $screen->effects);

        $screen = Livewire::test(Banner::class)
            ->dispatch('echo-private:inbox,.channel.status', ['channel_id' => $canal->id, 'status' => 'WORKING']);
        $this->assertArrayHasKey('html', $screen->effects);
    }

    public function test_canal_que_cai_aparece_pelo_channel_status_com_o_numero_igual(): void
    {
        $dono = User::factory()->create();
        $this->estourar($dono);
        $this->actingAs($dono);
        $screen = Livewire::test(Banner::class)->assertDontSeeHtml('data-alert="connection-down"');

        $canal = Channel::factory()->create([
            'waha_session' => 'caido', 'active' => true, 'status' => ChannelStatus::STARTING,
            'down_since' => now()->subMinutes(10), 'down_alerted_at' => now()->subMinutes(5),
        ]);
        $screen->dispatch('echo-private:inbox,.channel.status', ['channel_id' => $canal->id, 'status' => 'STARTING']);

        $this->assertArrayHasKey('html', $screen->effects);
        $screen->assertSeeHtml('data-alert="connection-down"');
    }

    public function test_numero_que_muda_conta_uma_vez_so_na_requisicao(): void
    {
        $dono = User::factory()->create();
        $this->actingAs($dono);
        $screen = Livewire::test(Banner::class);
        $this->estourar($dono);

        DB::enableQueryLog();
        $screen->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => 999]);
        $contagens = collect(DB::getQueryLog())->filter(fn (array $q): bool => str_contains($q['query'], 'count(*)') && str_contains($q['query'], 'sla_due_at'));

        $this->assertCount(1, $contagens);
    }

    public function test_dois_eventos_na_mesma_requisicao_mantem_o_redesenho(): void
    {
        $dono = User::factory()->create();
        $this->actingAs($dono);
        $screen = Livewire::test(Banner::class);
        $this->estourar($dono);

        $screen->update(calls: [['method' => 'onTicketUpdated', 'params' => [], 'path' => ''], ['method' => 'onTicketUpdated', 'params' => [], 'path' => '']]);

        $this->assertArrayHasKey('html', $screen->effects);
        $screen->assertSee('SLA estourado: 1');
    }

    public function test_refresh_completo_regrava_o_numero_guardado(): void
    {
        $dono = User::factory()->create();
        $this->actingAs($dono);
        $screen = Livewire::test(Banner::class);

        $this->estourar($dono);
        $screen->call('$refresh')->assertSee('SLA estourado: 1');
        $screen->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => 999]);

        $this->assertArrayNotHasKey('html', $screen->effects);
    }

    private function xpath(string $html): \DOMXPath
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new \DOMXPath($dom);
    }

    public function test_as_duas_regioes_existem_sem_nenhum_estado_e_ficam_dentro_da_linha(): void
    {
        $this->actingAs(User::factory()->create());
        $xpath = $this->xpath(Livewire::test(Banner::class)->html());

        $this->assertSame(1, $xpath->query('//*[@data-alert-line]//*[@role="alert"][@aria-live="assertive"]')->length);
        $this->assertSame(1, $xpath->query('//*[@data-alert-line]//*[@role="status"][@aria-live="polite"]')->length);
        $this->assertSame(1, $xpath->query('//*[@data-alert-line]//*[@data-dismiss-all]')->length);
    }

    public function test_canal_caido_vira_item_critico_com_silenciar_e_ver_canais_so_para_admin(): void
    {
        Channel::factory()->create(['name' => 'Comercial', 'status' => ChannelStatus::FAILED]);

        $this->actingAs(User::factory()->create(['role' => UserRole::ATENDENTE]));
        $html = Livewire::test(Banner::class)->html();
        $item = $this->xpath($html)->query('//*[@role="alert"]//*[@data-alert="connection-down"]');

        $this->assertSame(1, $item->length);
        $this->assertStringContainsString('WhatsApp desconectado: Comercial', preg_replace('/\s+/', ' ', $item->item(0)->textContent));
        $this->assertStringContainsString('aria-label="Ações do aviso de WhatsApp"', $html);
        $this->assertStringContainsString('wire:click="mute(15)"', $html);
        $this->assertStringContainsString('wire:click="mute(60)"', $html);
        $this->assertStringContainsString('Silenciar som 15 min', $html);
        $this->assertStringContainsString('Silenciar 1 h', $html);
        $this->assertStringNotContainsString('Ver canais', $html);

        $this->actingAs(User::factory()->create(['role' => UserRole::ADMIN]));
        $this->assertStringContainsString('Ver canais', Livewire::test(Banner::class)->html());
    }

    public function test_sla_estourado_tem_o_numero_e_o_link_abrir_na_regiao_de_status(): void
    {
        $dono = User::factory()->create();
        Ticket::factory()->count(2)->create([
            'channel_id' => Channel::factory()->create(['status' => ChannelStatus::WORKING])->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $dono->id,
            'waiting_since' => now()->subHour(),
            'sla_due_at' => now()->subMinutes(5),
        ]);
        $this->actingAs($dono);

        $xpath = $this->xpath(Livewire::test(Banner::class)->html());
        $item = $xpath->query('//*[@role="status"]//*[@data-alert="sla-breached"]');

        $this->assertSame(1, $item->length);
        $this->assertStringContainsString('SLA estourado: 2', preg_replace('/\s+/', ' ', $item->item(0)->textContent));
        $link = $xpath->query('.//a[normalize-space()="Abrir"]', $item->item(0));
        $this->assertSame(1, $link->length);
        $this->assertSame(route('inbox'), $link->item(0)->getAttribute('href'));
    }

    public function test_voltou_e_item_dispensavel_do_tipo_recovered(): void
    {
        $canal = Channel::factory()->create(['name' => 'Comercial', 'status' => ChannelStatus::WORKING]);
        $this->actingAs(User::factory()->create());

        $html = Livewire::test(Banner::class)->call('onChannelStatus', ['channel_id' => $canal->id, 'status' => 'WORKING'])->html();
        $item = $this->xpath($html)->query('//*[@role="status"]//*[@data-alert="connection-up"][@data-dismiss="recovered"]');

        $this->assertSame(1, $item->length);
        $this->assertStringContainsString('WhatsApp voltou: Comercial', preg_replace('/\s+/', ' ', $item->item(0)->textContent));
    }

    public function test_layout_nao_inclui_mais_o_alerts_local(): void
    {
        $this->assertFileDoesNotExist(resource_path('views/components/alerts-local.blade.php'));
        $this->assertStringNotContainsString('alerts-local', (string) file_get_contents(resource_path('views/layouts/inbox.blade.php')));
        $this->assertStringNotContainsString('alerts-local', (string) file_get_contents(resource_path('views/layouts/app.blade.php')));
    }

    public function test_pagina_tem_um_so_dispensar_todos_e_nenhum_botao_por_item(): void
    {
        $this->actingAs(User::factory()->create());
        $html = (string) $this->get(route('inbox'))->assertOk()->getContent();
        $this->assertSame(1, $this->xpath($html)->query('//*[@data-dismiss-all]')->length);
        $this->assertStringNotContainsString('data-dismiss-button', $html);
        $this->assertStringNotContainsString('text-[13px]', (string) file_get_contents(resource_path('views/livewire/alerts/banner.blade.php')));
    }

    public function test_linha_vazia_perde_o_espaco_mas_nao_esconde_as_regioes_do_leitor_de_tela(): void
    {
        $css = (string) file_get_contents(resource_path('css/app.css'));
        $empty = ':not(:has([data-dismiss]:not([hidden]):not([data-dismissed])))';

        preg_match('/\[data-alert-line\]'.preg_quote($empty, '/').'\s*\{([^}]*)\}/', $css, $line);
        preg_match('/\[data-alert-line\]'.preg_quote($empty, '/').' \[data-dismiss-all\]\s*\{([^}]*)\}/', $css, $button);

        $this->assertNotEmpty($line, 'falta a regra da linha vazia');
        $this->assertStringNotContainsString('display', $line[1]);
        $this->assertStringContainsString('padding', $line[1]);
        $this->assertStringContainsString('margin', $line[1]);
        $this->assertNotEmpty($button, 'falta esconder o botão da linha vazia');
        $this->assertStringContainsString('display: none', $button[1]);
    }
}
