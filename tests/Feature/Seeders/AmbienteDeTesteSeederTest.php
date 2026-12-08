<?php

namespace Tests\Feature\Seeders;

use App\Enums\ChannelStatus;
use App\Enums\DeliveryStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\NoteOrigin;
use App\Enums\SectorStatus;
use App\Enums\TagScope;
use App\Enums\TicketStatus;
use App\Models\Channel;
use App\Models\CloseReason;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Setting;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use App\Services\Inbox\ResendTicketMessage;
use App\Services\Reports\AttendanceReport;
use App\Services\Setup\DefaultSectors;
use Database\Seeders\AmbienteDeTesteSeeder;
use Database\Seeders\Cenarios\EncerradosComMotivo;
use Database\Seeders\Cenarios\EtiquetasDosDoisEscopos;
use Database\Seeders\Cenarios\FilaCheia;
use Database\Seeders\Cenarios\FilaDe150ComConversaLonga;
use Database\Seeders\Cenarios\UsuariosDeTeste;
use Database\Seeders\TagSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\BroadcastNotificationCreated;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Once;
use RuntimeException;
use Tests\TestCase;

class AmbienteDeTesteSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_o_seed_nao_grava_no_disco_de_midia_real(): void
    {
        $this->assertStringContainsString('storage/framework/testing/', str_replace('\\', '/', Message::mediaDisk()->path('seed')));
    }

    public function test_cria_os_usuarios_de_teste(): void
    {
        $this->seed(AmbienteDeTesteSeeder::class);

        $admin = User::query()->where('email', AmbienteDeTesteSeeder::ADMIN_EMAIL)->firstOrFail();
        $atendente = User::query()->where('email', AmbienteDeTesteSeeder::ATENDENTE_EMAIL)->firstOrFail();

        $this->assertSame(Sector::query()->count(), $admin->sectors()->count());
        $this->assertSame(2, $atendente->sectors()->count());
        $this->assertTrue($atendente->active);
        $this->assertTrue(Hash::check(AmbienteDeTesteSeeder::SENHA, $atendente->password));
        $this->assertTrue(Hash::check(AmbienteDeTesteSeeder::SENHA, $admin->password));
    }

    public function test_usuarios_de_teste_sozinho_tem_setores(): void
    {
        $this->seed(UsuariosDeTeste::class);

        $admin = User::query()->where('email', AmbienteDeTesteSeeder::ADMIN_EMAIL)->firstOrFail();
        $atendente = User::query()->where('email', AmbienteDeTesteSeeder::ATENDENTE_EMAIL)->firstOrFail();
        $this->assertGreaterThan(2, Sector::query()->count());
        $this->assertSame(Sector::query()->count(), $admin->sectors()->count());
        $this->assertSame(2, $atendente->sectors()->count());
    }

    public function test_usuarios_de_teste_sozinho_cria_setores_mesmo_com_a_marca(): void
    {
        Setting::put(DefaultSectors::MARK, true);

        $this->seed(UsuariosDeTeste::class);

        $this->assertEqualsCanonicalizing(DefaultSectors::NAMES, Sector::query()->where('status', SectorStatus::ATIVO)->pluck('name')->all());
        $atendente = User::query()->where('email', AmbienteDeTesteSeeder::ATENDENTE_EMAIL)->firstOrFail();
        $this->assertSame(2, $atendente->sectors()->where('status', SectorStatus::ATIVO)->count());
    }

    public function test_usuarios_de_teste_reativa_setor_apagado_ou_desativado_pelo_nome(): void
    {
        Setting::put(DefaultSectors::MARK, true);
        Sector::factory()->create(['name' => 'Vendas', 'status' => SectorStatus::DESATIVADO])->delete();
        Sector::factory()->create(['name' => 'SAC', 'status' => SectorStatus::DESATIVADO]);

        $this->seed(UsuariosDeTeste::class);

        $this->assertEqualsCanonicalizing(DefaultSectors::NAMES, Sector::query()->where('status', SectorStatus::ATIVO)->pluck('name')->all());
        $this->assertSame(5, Sector::withTrashed()->count());
    }

    public function test_cobre_cada_cenario(): void
    {
        $this->seed(AmbienteDeTesteSeeder::class);
        $admin = User::query()->where('email', AmbienteDeTesteSeeder::ADMIN_EMAIL)->firstOrFail();

        $this->assertSame(ChannelStatus::WORKING, Channel::query()->firstOrFail()->status);
        $this->assertNotNull(Channel::query()->firstOrFail()->phone);

        foreach ([TicketStatus::PENDENTE, TicketStatus::AGUARDANDO, TicketStatus::ENCERRADO] as $status) {
            $this->assertTrue(Ticket::query()->where('status', $status)->exists(), $status->value);
        }
        $this->assertTrue(Ticket::query()->where('status', TicketStatus::EM_ATENDIMENTO)->where('assigned_user_id', $admin->id)->exists());

        $longo = Contact::query()->whereRaw('char_length(name) >= 60')->firstOrFail();
        $this->assertGreaterThanOrEqual(1, $longo->tickets()->where('status', '!=', TicketStatus::ENCERRADO)->count());

        $this->assertTrue(Message::query()->where('direction', MessageDirection::IN)->where('body', 'Oi')->exists());
        $this->assertTrue(Message::query()->where('direction', MessageDirection::OUT)->where('body', 'Ok')->exists());
        $this->assertTrue(Message::query()->whereRaw('char_length(body) >= 500')->exists());
        $citada = Message::query()->whereNotNull('quoted_wa_message_id')->firstOrFail();
        $this->assertNotNull($citada->quoted_snapshot);

        $this->assertTrue(Contact::query()->whereHas('tags', fn ($q) => $q->where('scope', TagScope::CONTATO))->exists());
        $this->assertTrue(Ticket::query()->whereHas('tags', fn ($q) => $q->where('scope', TagScope::CONVERSA))->exists());
        $contatoEtiquetado = Contact::query()->where('name', EtiquetasDosDoisEscopos::NOME_DO_CONTATO)->firstOrFail();
        $this->assertTrue($contatoEtiquetado->tags()->exists());
        $this->assertTrue(Tag::query()->where('scope', TagScope::CONTATO)->whereNotIn('id', $contatoEtiquetado->tags()->pluck('tags.id'))->exists());
        $ticketEtiquetado = $contatoEtiquetado->tickets()->firstOrFail();
        $this->assertTrue($ticketEtiquetado->tags()->exists());
        $this->assertTrue(Tag::query()->where('scope', TagScope::CONVERSA)->whereNotIn('id', $ticketEtiquetado->tags()->pluck('tags.id'))->exists());

        $this->assertTrue(TicketNote::query()->whereHas('ticket', fn ($q) => $q->where('status', '!=', TicketStatus::ENCERRADO))->exists());
        $this->assertTrue(Contact::query()->where('name', FilaDe150ComConversaLonga::NOME_DA_CONVERSA_LONGA)->exists());

        $alertas = $admin->notifications()->get();
        $this->assertSame(3, $alertas->count());
        $sla = $alertas->filter(fn ($n) => $n->data['kind'] === 'sla_breached');
        $this->assertSame(2, $sla->count());
        $status = $sla->map(fn ($n) => Ticket::query()->findOrFail($n->data['ticket_id'])->status)->all();
        $this->assertContains(TicketStatus::ENCERRADO, $status);
        $this->assertNotEmpty(array_filter($status, fn ($s) => $s !== TicketStatus::ENCERRADO));
        $recuperacao = $alertas->firstWhere('data.kind', 'recovery');
        $this->assertSame(0, $recuperacao->data['messages']);
        $this->assertSame('recovered', $recuperacao->data['state']);
    }

    public function test_tem_audios_do_cliente_e_da_equipe_com_arquivo_wav_no_disco_de_midia(): void
    {
        $this->seed(AmbienteDeTesteSeeder::class);

        $audios = Message::query()->with('ticket')->where('type', 'media')->where('media_mime', 'audio/wav')
            ->whereHas('ticket.contact', fn ($q) => $q->where('name', 'Cliente com Áudios'))->get();
        $this->assertCount(2, $audios);
        $this->assertSame($audios->first()->ticket_id, $audios->last()->ticket_id);
        $this->assertNotSame(TicketStatus::ENCERRADO, $audios->first()->ticket->status);
        $this->assertNotNull($audios->firstWhere('direction', MessageDirection::OUT)->author_user_id);
        $this->assertTrue($audios->contains('direction', MessageDirection::IN));
        $this->assertTrue($audios->contains('direction', MessageDirection::OUT));

        foreach ($audios as $audio) {
            $bytes = Message::mediaDisk()->get((string) $audio->media_path);
            $this->assertNotEmpty($audio->media_name);
            $this->assertSame('RIFF', substr($bytes, 0, 4));
            $this->assertSame('WAVE', substr($bytes, 8, 4));
            $this->assertSame($audio->media_size, strlen($bytes));
            $this->assertGreaterThan(40_000, strlen($bytes));
        }
    }

    public function test_tem_conversa_longa_com_fotos_figurinha_pdf_e_audio_no_disco_de_midia(): void
    {
        $this->seed(AmbienteDeTesteSeeder::class);

        $contato = Contact::query()->where('name', 'Cliente com Mídias')->firstOrFail();
        $ticket = $contato->tickets()->where('status', TicketStatus::EM_ATENDIMENTO)->firstOrFail();
        $this->assertSame(AmbienteDeTesteSeeder::ADMIN_EMAIL, $ticket->assignee->email);

        $mensagens = $ticket->messages()->get();
        $this->assertGreaterThanOrEqual(40, $mensagens->count());

        $midias = $mensagens->where('type', 'media');
        foreach (['image/png' => 3, 'image/webp' => 1, 'application/pdf' => 1, 'audio/wav' => 1] as $mime => $quantas) {
            $this->assertCount($quantas, $midias->where('media_mime', $mime), $mime);
        }
        foreach ($midias as $m) {
            $this->assertTrue(Message::mediaDisk()->exists((string) $m->media_path), (string) $m->media_name);
        }

        $tamanhos = fn (string $nome) => getimagesizefromstring(Message::mediaDisk()->get((string) $midias->firstWhere('media_name', $nome)->media_path));
        $this->assertSame([600, 800], array_slice($tamanhos('foto-em-pe.png'), 0, 2));
        $this->assertSame([800, 450], array_slice($tamanhos('foto-deitada.png'), 0, 2));
        $this->assertNotFalse($tamanhos('foto-sem-medida.png'));
        $medida = fn (string $nome) => [$midias->firstWhere('media_name', $nome)->media_width, $midias->firstWhere('media_name', $nome)->media_height];
        $this->assertSame([600, 800], $medida('foto-em-pe.png'));
        $this->assertSame([800, 450], $medida('foto-deitada.png'));
        $this->assertSame([null, null], $medida('foto-sem-medida.png'));
        $this->assertSame([512, 512], $medida('figurinha.webp'));
        $this->assertSame([512, 512], array_slice($tamanhos('figurinha.webp'), 0, 2));
        $pdf = Message::mediaDisk()->get((string) $midias->firstWhere('media_mime', 'application/pdf')->media_path);
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertSame(1, preg_match('/startxref\n(\d+)\n%%EOF\n$/', $pdf, $m));
        $this->assertSame('xref', substr($pdf, (int) $m[1], 4));
    }

    public function test_tem_a_conversa_das_bolhas_como_no_whatsapp(): void
    {
        $this->seed(AmbienteDeTesteSeeder::class);

        $ticket = Contact::query()->where('name', 'Cliente das Bolhas')->firstOrFail()->tickets()->firstOrFail();
        $this->assertSame(TicketStatus::EM_ATENDIMENTO, $ticket->status);
        $this->assertSame(AmbienteDeTesteSeeder::ADMIN_EMAIL, $ticket->assignee->email);
        $m = $ticket->messages()->orderBy('sent_at')->orderBy('id')->get();
        $fuso = config('app.display_timezone');

        $this->assertCount(2, $m->map(fn (Message $x) => $x->sent_at->setTimezone($fuso)->toDateString())->unique());
        $this->assertTrue($m->contains(fn (Message $x) => $x->type === 'text' && $x->direction === MessageDirection::IN && str_contains($x->body, "\n")));

        $painel = $m->map(fn (Message $x) => $x->direction === MessageDirection::OUT && $x->origin === MessageOrigin::PAINEL && $x->type === 'text' && $x->author_user_id !== null);
        $this->assertTrue($painel->chunkWhile(fn ($v, $k, $c) => $v === $c->last())->contains(fn ($c) => $c->first() && $c->count() >= 2));
        $this->assertTrue($m->contains(fn (Message $x) => $x->type === 'text' && $x->direction === MessageDirection::OUT && $x->origin === MessageOrigin::FORA_DO_PAINEL));
        $this->assertTrue($m->contains(fn (Message $x) => $x->revoked_at !== null));

        $audios = $m->filter(fn (Message $x) => str_starts_with((string) $x->media_mime, 'audio/'))->filter(fn (Message $x) => $x->media_waveform !== null);
        foreach ([[MessageDirection::IN, MessageOrigin::CONTATO], [MessageDirection::OUT, MessageOrigin::FORA_DO_PAINEL]] as [$direcao, $origem]) {
            $audio = $audios->first(fn (Message $x) => $x->direction === $direcao && $x->origin === $origem);
            $this->assertNotNull($audio, $origem->value);
            $this->assertCount(64, $audio->media_waveform);
            $this->assertGreaterThan(1, count(array_unique($audio->media_waveform)));
            $this->assertSame([], array_filter($audio->media_waveform, fn ($v) => $v < 0 || $v > 100));
            $this->assertGreaterThan(0, $audio->media_seconds);
            $this->assertTrue(Message::mediaDisk()->exists((string) $audio->media_path));
        }

        $figurinhas = $m->where('media_mime', 'image/webp');
        $this->assertCount(2, $figurinhas);
        $this->assertCount(2, $figurinhas->pluck('direction')->unique());
        foreach ($figurinhas as $f) {
            $this->assertSame('', $f->body);
            $this->assertNull($f->quoted_wa_message_id);
            $this->assertSame(1, $f->reactions()->count());
            $this->assertTrue(Message::mediaDisk()->exists((string) $f->media_path));
        }

        // Reação também em bolha de texto, do cliente e da equipe, para ver a pastilha na bolha normal.
        foreach ([MessageDirection::IN, MessageDirection::OUT] as $direcao) {
            $this->assertTrue($m->contains(fn (Message $x) => $x->type === 'text' && $x->direction === $direcao && $x->reactions()->exists()), "reação em texto {$direcao->value}");
        }

        $pdf = $m->firstWhere('media_mime', 'application/pdf');
        $this->assertSame(MessageDirection::IN, $pdf->direction);
        $this->assertGreaterThan(80, mb_strlen($pdf->media_name));
        $this->assertTrue(Message::mediaDisk()->exists((string) $pdf->media_path));

        $foto = $m->firstWhere('media_mime', 'image/png');
        $resposta = $m->firstWhere('quoted_wa_message_id', $foto->wa_message_id);
        $this->assertNotNull($resposta);
        $this->assertNotNull($resposta->quoted_snapshot);
    }

    public function test_alertas_do_sino_gravam_so_no_banco_sem_broadcast(): void
    {
        Event::fake([BroadcastNotificationCreated::class]);

        $this->seed(AmbienteDeTesteSeeder::class);

        Event::assertNotDispatched(BroadcastNotificationCreated::class);
        $this->assertSame(3, User::query()->where('email', AmbienteDeTesteSeeder::ADMIN_EMAIL)->firstOrFail()->notifications()->count());
    }

    public function test_canal_parado_nao_e_reaproveitado(): void
    {
        Channel::factory()->create();

        $this->seed(AmbienteDeTesteSeeder::class);

        $this->assertTrue(Channel::query()->where('status', ChannelStatus::WORKING)->exists());
    }

    public function test_oi_ok_e_citacao_ficam_em_ticket_aberto_e_apontam_para_a_mensagem_certa(): void
    {
        $this->seed(AmbienteDeTesteSeeder::class);

        $admin = User::query()->where('email', AmbienteDeTesteSeeder::ADMIN_EMAIL)->firstOrFail();
        foreach (['Oi', 'Ok'] as $corpo) {
            $ticket = Message::query()->where('body', $corpo)->firstOrFail()->ticket;
            $this->assertSame(TicketStatus::EM_ATENDIMENTO, $ticket->status, $corpo);
            $this->assertSame($admin->id, $ticket->assigned_user_id, $corpo);
        }
        $citacao = Message::query()->whereNotNull('quoted_wa_message_id')->firstOrFail();
        $alvo = Message::query()->where('wa_message_id', $citacao->quoted_wa_message_id)->firstOrFail();
        $this->assertSame($citacao->ticket_id, $alvo->ticket_id);
        $this->assertGreaterThanOrEqual(500, mb_strlen($alvo->body));
    }

    public function test_cobre_cartoes_com_canal_mais_etiquetas_e_sino_mudo(): void
    {
        $this->seed(AmbienteDeTesteSeeder::class);

        Once::flush();
        $this->assertTrue(Channel::showsNumberInHeader());

        $abertos = Ticket::query()->where('status', '!=', TicketStatus::ENCERRADO)->with(['contact.tags', 'tags'])->get();
        $this->assertTrue($abertos->contains(fn (Ticket $t) => $t->contact->tags->count() + $t->tags->count() >= 7));
        $this->assertTrue($abertos->contains(fn (Ticket $t) => $t->isSlaAlarmMuted()));
    }

    public function test_rodar_duas_vezes_nao_duplica_usuarios_nem_canais_nem_o_cartao_com_detalhes(): void
    {
        $this->seed(AmbienteDeTesteSeeder::class);
        $this->seed(AmbienteDeTesteSeeder::class);

        $this->assertSame(1, User::query()->where('email', AmbienteDeTesteSeeder::ADMIN_EMAIL)->count());
        $this->assertSame(1, User::query()->where('email', AmbienteDeTesteSeeder::ATENDENTE_EMAIL)->count());
        $this->assertSame(2, Channel::query()->count());
        $this->assertSame(1, Ticket::query()->whereNotNull('sla_alarm_muted_at')->count());
    }

    public function test_recusa_rodar_em_producao(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        try {
            $this->app->make(AmbienteDeTesteSeeder::class)->run();
            $this->fail('Deveria recusar em produção.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('local', $e->getMessage());
        }

        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, Sector::query()->count());
    }

    public function test_cada_cenario_recusa_rodar_em_producao(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        foreach (glob(database_path('seeders/Cenarios/*.php')) as $arquivo) {
            $classe = (new \ReflectionClass(UsuariosDeTeste::class))->getNamespaceName().'\\'.basename($arquivo, '.php');
            try {
                $this->app->make($classe)->run();
                $this->fail($classe.' deveria recusar em produção.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('local', $e->getMessage(), $classe);
            }
        }

        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, Channel::query()->count());
        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_tem_conversa_da_automacao(): void
    {
        $this->seed(AmbienteDeTesteSeeder::class);

        $resposta = Message::query()->where('origin', MessageOrigin::BOT)->firstOrFail();
        $nota = TicketNote::query()->where('origin', NoteOrigin::BOT)->firstOrFail();
        $this->assertSame($resposta->ticket_id, $nota->ticket_id);
        $this->assertNull($nota->user_id);
        $this->assertTrue(Message::query()->where('ticket_id', $resposta->ticket_id)->where('direction', MessageDirection::IN)->exists());
    }

    public function test_cria_tickets_com_sla_estourado_e_a_vencer(): void
    {
        $this->seed(AmbienteDeTesteSeeder::class);

        $abertos = Ticket::query()->where('status', TicketStatus::AGUARDANDO)->whereNotNull('waiting_since')->whereNotNull('sla_due_at');
        $this->assertTrue((clone $abertos)->where('sla_due_at', '<', now())->exists(), 'prazo estourado');
        $this->assertTrue((clone $abertos)->where('sla_due_at', '>', now())->exists(), 'prazo a vencer');
    }

    public function test_cria_encerrados_com_motivo_um_deles_desativado_e_o_cliente_com_historico(): void
    {
        $this->seed(AmbienteDeTesteSeeder::class);

        $resolvido = Ticket::query()->where('close_reason_id', CloseReason::query()->where('name', 'Resolvido')->value('id'))->whereNotNull('close_summary')->firstOrFail();
        $duplicado = CloseReason::query()->where('name', 'Duplicado')->firstOrFail();
        $this->assertFalse($duplicado->active);
        $encerrado = Ticket::query()->where('close_reason_id', $duplicado->id)->firstOrFail();
        $this->assertSame(TicketStatus::ENCERRADO, $encerrado->status);
        $this->assertSame($duplicado->id, $encerrado->events()->where('type', 'closed')->firstOrFail()->payload['close_reason_id']);
        $this->assertGreaterThanOrEqual(2, Ticket::query()->where('contact_id', $resolvido->contact_id)->count());
        $this->assertSame(EncerradosComMotivo::NOME_DO_CONTATO, $resolvido->contact->name);
    }

    public function test_encerrado_do_cliente_com_historico_tem_conversa_em_dois_dias(): void
    {
        $this->seed(AmbienteDeTesteSeeder::class);

        $fuso = config('app.display_timezone');
        $ticket = Ticket::query()->whereHas('contact', fn ($q) => $q->where('name', EncerradosComMotivo::NOME_DO_CONTATO))
            ->whereNotNull('close_summary')->firstOrFail();
        $mensagens = $ticket->messages()->orderBy('sent_at')->get();

        $this->assertSame(
            [now($fuso)->subDay()->toDateString(), now($fuso)->toDateString()],
            $mensagens->map(fn (Message $m) => $m->sent_at->setTimezone($fuso)->toDateString())->unique()->values()->all(),
        );
        $this->assertTrue($mensagens->contains(fn (Message $m) => $m->direction === MessageDirection::IN));
        $autores = $mensagens->where('direction', MessageDirection::OUT)->pluck('author_user_id')->unique();
        $this->assertCount(2, $autores);
        $this->assertTrue($mensagens->every(fn (Message $m) => $m->sent_at->lessThanOrEqualTo(now())));
    }

    public function test_cria_a_conversa_de_dois_dias_da_maria_souza(): void
    {
        $this->seed(AmbienteDeTesteSeeder::class);

        $ticket = Ticket::query()->whereHas('contact', fn ($q) => $q->where('name', 'Maria Souza'))->firstOrFail();
        $fuso = config('app.display_timezone');
        $mensagens = $ticket->messages()->orderBy('sent_at')->get();
        $tipo = fn (Message $m): string => match (true) {
            $m->origin === MessageOrigin::BOT => 'bot',
            $m->direction === MessageDirection::IN => 'cliente',
            default => 'equipe',
        };
        $dia = fn (Message $m): string => $m->sent_at->setTimezone($fuso)->toDateString();

        $ontem = $mensagens->filter(fn (Message $m) => $dia($m) === now($fuso)->subDay()->toDateString());
        $hoje = $mensagens->filter(fn (Message $m) => $dia($m) === now($fuso)->toDateString());
        $this->assertCount(7, $ontem->merge($hoje));
        $this->assertSame(['cliente', 'cliente', 'equipe'], $ontem->map($tipo)->values()->all());
        $this->assertSame(['cliente', 'equipe', 'equipe', 'bot'], $hoje->map($tipo)->values()->all());

        $equipeHoje = $hoje->filter(fn (Message $m) => $tipo($m) === 'equipe')->values();
        $this->assertNotSame($equipeHoje[0]->author_user_id, $equipeHoje[1]->author_user_id);
        $this->assertNotNull($equipeHoje[0]->author_user_id);
        $this->assertNotNull($equipeHoje[1]->author_user_id);

        $nota = TicketNote::query()->where('ticket_id', $ticket->id)->firstOrFail();
        $this->assertTrue($nota->created_at->gt($equipeHoje[0]->sent_at) && $nota->created_at->lt($equipeHoje[1]->sent_at));
    }

    public function test_cria_o_cenario_de_relatorios_do_mes(): void
    {
        $this->seed(AmbienteDeTesteSeeder::class);

        $medidos = Ticket::query()->whereNotNull('first_human_reply_at')->whereNotNull('first_wait_started_at')->whereNotNull('assigned_user_id')->get();
        $fuso = config('app.display_timezone');

        $this->assertGreaterThanOrEqual(20, $medidos->map(fn (Ticket $t) => $t->opened_at->setTimezone($fuso)->toDateString())->unique()->count());
        $this->assertSame(3, $medidos->pluck('assigned_user_id')->unique()->count());
        $this->assertGreaterThanOrEqual(2, $medidos->pluck('sector_id')->filter()->unique()->count());

        $diasDaSemana = Message::query()->where('direction', MessageDirection::IN->value)->get()->map(fn (Message $m) => $m->sent_at->setTimezone($fuso)->dayOfWeek)->unique();
        $this->assertGreaterThanOrEqual(5, $diasDaSemana->count());
        $this->assertTrue($diasDaSemana->contains(0) || $diasDaSemana->contains(6));

        $this->assertGreaterThanOrEqual(1, Ticket::query()->slaOverdue(now())->count());
        $this->assertGreaterThanOrEqual(1, Ticket::query()->slaNear(now())->count());
        $this->assertSame(0, Ticket::query()->whereNotNull('sla_due_at')->whereNull('sla_warn_at')->count());

        // Trava das medianas: o relatório de 30 dias precisa ter quem fica acima e quem fica abaixo do SLA de 10 min (600 s).
        $medianas = array_filter(array_column(app(AttendanceReport::class)->for(now()->subDays(30), now(), 10)['by_agent'], 'median_seconds'), fn ($m) => $m !== null);
        $this->assertNotEmpty(array_filter($medianas, fn (int $m) => $m > 600));
        $this->assertNotEmpty(array_filter($medianas, fn (int $m) => $m <= 600));
    }

    public function test_fila_cheia_tem_quarenta_conversas_abertas_com_dois_atendentes(): void
    {
        $this->seed([TagSeeder::class, UsuariosDeTeste::class, FilaCheia::class]);

        $this->assertSame(FilaCheia::AGUARDANDO, Ticket::query()->where('status', TicketStatus::AGUARDANDO)->count());
        $this->assertSame(FilaCheia::EM_ATENDIMENTO, Ticket::query()->where('status', TicketStatus::EM_ATENDIMENTO)->count());
        $this->assertSame(FilaCheia::PENDENTE, Ticket::query()->where('status', TicketStatus::PENDENTE)->count());
        $this->assertSame(40, Ticket::query()->count());

        $emAtendimento = Ticket::query()->where('status', TicketStatus::EM_ATENDIMENTO);
        $this->assertSame(2, (clone $emAtendimento)->distinct()->count('assigned_user_id'));
        $this->assertSame(6, (clone $emAtendimento)->where('assigned_user_id', UsuariosDeTeste::admin()->id)->count());
        $this->assertSame(2, (clone $emAtendimento)->whereNotNull('auto_close_paused_at')->count());

        $this->assertGreaterThanOrEqual(1, Ticket::query()->slaOverdue(now())->count());
        $this->assertGreaterThanOrEqual(1, Ticket::query()->slaNear(now())->count());
        $this->assertGreaterThanOrEqual(8, Ticket::query()->whereHas('tags', fn ($q) => $q->where('scope', TagScope::CONVERSA))->count());

        $atendente = User::query()->where('email', AmbienteDeTesteSeeder::ATENDENTE_EMAIL)->firstOrFail();
        $setoresDele = $atendente->sectors()->pluck('sectors.id')->all();
        $this->assertSame(0, Ticket::query()->where('assigned_user_id', $atendente->id)->whereNotIn('sector_id', $setoresDele)->count());
        $this->assertSame(0, Ticket::query()->whereDoesntHave('messages')->count());

        foreach (Ticket::query()->where('status', TicketStatus::AGUARDANDO)->get() as $t) {
            $this->assertEquals($t->waiting_since->addMinutes(35), $t->sla_warn_at);
            $this->assertEquals($t->waiting_since->addMinutes(45), $t->sla_due_at);
            $this->assertEquals($t->waiting_since, $t->first_wait_started_at);
        }

        foreach (Ticket::query()->with('messages')->get() as $t) {
            $ultima = $t->messages->where('direction', MessageDirection::IN)->max('sent_at');
            $this->assertEquals($ultima, $t->last_inbound_at);
        }

        $this->assertGreaterThanOrEqual(4, DB::table('ticket_tag')->distinct()->count('tag_id'));
        $this->assertSame(0, Ticket::query()->whereNotNull('auto_close_paused_at')->where('status', '!=', TicketStatus::EM_ATENDIMENTO)->count());
    }

    public function test_fila_de_150_com_conversa_longa_para_medir(): void
    {
        $this->seed([TagSeeder::class, UsuariosDeTeste::class, FilaDe150ComConversaLonga::class]);
        $admin = UsuariosDeTeste::admin();
        $atendente = User::query()->where('email', AmbienteDeTesteSeeder::ATENDENTE_EMAIL)->firstOrFail();

        $this->assertSame(FilaDe150ComConversaLonga::AGUARDANDO, Ticket::query()->where('status', TicketStatus::AGUARDANDO)->count());
        $this->assertSame(FilaDe150ComConversaLonga::EM_ATENDIMENTO, Ticket::query()->where('status', TicketStatus::EM_ATENDIMENTO)->count());
        $this->assertSame(150, Ticket::query()->open()->visibleTo($admin)->count());
        $this->assertSame(2, Ticket::query()->where('status', TicketStatus::EM_ATENDIMENTO)->distinct()->count('assigned_user_id'));
        $this->assertSame(0, Ticket::query()->where('assigned_user_id', $atendente->id)->whereNotIn('sector_id', $atendente->sectors()->pluck('sectors.id'))->count());
        $this->assertSame(0, Ticket::query()->whereDoesntHave('messages')->count());

        foreach (Ticket::query()->with('messages')->get() as $t) {
            $this->assertEquals($t->messages->where('direction', MessageDirection::IN)->max('sent_at'), $t->last_inbound_at);
        }

        $this->assertSame(0, Ticket::query()->whereNotNull('first_human_reply_at')->count());
        $this->assertSame(0, Ticket::query()->whereNotNull('sla_due_at')->whereNull('sla_warn_at')->count());
        $this->assertSame(0, Message::query()->whereIn('body', ['Oi', 'Ok'])->orWhere('origin', MessageOrigin::BOT)->count());
        $this->assertSame(0, Contact::query()->whereRaw('char_length(name) >= 60')->count());

        $ticket = Contact::query()->where('name', FilaDe150ComConversaLonga::NOME_DA_CONVERSA_LONGA)->firstOrFail()->tickets()->firstOrFail();
        $this->assertSame(TicketStatus::EM_ATENDIMENTO, $ticket->status);
        $this->assertSame($admin->id, $ticket->assigned_user_id);
        $this->assertSame(FilaDe150ComConversaLonga::MENSAGENS, $ticket->messages()->count());

        $fuso = config()->string('app.display_timezone');
        $dias = $ticket->messages()->get()->map(fn (Message $m) => $m->sent_at->setTimezone($fuso)->toDateString())->unique();
        $this->assertCount(2, $dias);

        $painel = $ticket->messages()->where('direction', MessageDirection::OUT)->where('origin', MessageOrigin::PAINEL);
        $this->assertSame(2, (clone $painel)->distinct()->count('author_user_id'));
        $this->assertGreaterThanOrEqual(1, $ticket->messages()->where('origin', MessageOrigin::FORA_DO_PAINEL)->count());

        $fotos = $ticket->messages()->where('media_mime', 'image/png');
        $audios = $ticket->messages()->where('media_mime', 'audio/wav');
        $this->assertSame(8, $fotos->count());
        $this->assertSame(8, $audios->count());
        $this->assertSame(4, $audios->get()->filter(fn (Message $m) => is_array($m->media_waveform) && count($m->media_waveform) === 64)->count());
        $this->assertSame(4, $audios->whereNull('media_waveform')->count());
        foreach ($ticket->messages()->whereNotNull('media_path')->get() as $m) {
            $this->assertTrue(Message::mediaDisk()->exists($m->media_path), $m->media_path);
        }

        $menor = $ticket->messages()->min('sent_at');
        $maior = $ticket->messages()->max('sent_at');
        $notas = TicketNote::query()->where('ticket_id', $ticket->id)->get();
        $this->assertCount(FilaDe150ComConversaLonga::NOTAS, $notas);
        foreach ($notas as $nota) {
            $this->assertTrue($nota->created_at->gt($menor) && $nota->created_at->lt($maior));
        }
        $this->assertSame(1, $notas->filter(fn (TicketNote $n) => ! empty($n->mentions))->count());

        $citada = $ticket->messages()->whereNotNull('quoted_snapshot')->firstOrFail();
        $alvo = $ticket->messages()->where('wa_message_id', $citada->quoted_wa_message_id)->firstOrFail();
        $this->assertGreaterThanOrEqual(500, mb_strlen($alvo->body));

        $this->assertSame(1, $ticket->messages()->whereNotNull('revoked_at')->count());
        $this->assertSame(1, $ticket->messages()->whereHas('edits')->count());
        $this->assertTrue($ticket->messages()->whereHas('reactions')->exists());

        $falha = [];
        foreach ($ticket->messages()->where('delivery_status', DeliveryStatus::FAILED)->get() as $m) {
            $falha[] = app(ResendTicketMessage::class)->kind($m, $admin);
        }
        $this->assertEqualsCanonicalizing(['confirm', 'safe'], $falha);

        $ultima = (clone $painel)->where('author_user_id', $admin->id)->orderByDesc('sent_at')->orderByDesc('id')->firstOrFail();
        $this->assertTrue($admin->can('edit', $ultima));
        $this->assertTrue($admin->can('revoke', $ultima));
        $this->assertTrue($admin->can('react', $ultima));
    }
}
