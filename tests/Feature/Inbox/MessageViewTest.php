<?php

namespace Tests\Feature\Inbox;

use App\Enums\DeliveryStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\MessageView;
use App\Services\Inbox\ResendTicketMessage;
use App\Services\Inbox\SendFailure;
use App\Services\Inbox\TranscriptTimeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** O que a bolha precisa para se desenhar, calculado fora do Blade. */
class MessageViewTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, mixed> $attributes */
    private function viewOf(array $attributes = [], bool $continues = false, ?User $viewer = null, bool $replies = false, bool $readonly = false): MessageView
    {
        $message = Message::factory()->make($attributes + ['ticket_id' => 1, 'channel_id' => 1, 'contact_id' => 1, 'type' => 'text', 'body' => 'Oi', 'sent_at' => now(), 'quoted_snapshot' => null, 'revoked_at' => null]);

        return new MessageView($message, $continues, $viewer, $replies, $readonly, now());
    }

    /** @return array<string, mixed> */
    private function media(string $mime, array $extra = []): array
    {
        return ['type' => 'media', 'body' => '', 'media_mime' => $mime, 'media_ref' => 'ref', ...$extra];
    }

    public function test_tique_segue_o_status_de_entrega(): void
    {
        $cases = [
            [DeliveryStatus::FAILED, ['Falhou', 'falhou ao enviar', 'text-danger']],
            [DeliveryStatus::READ, ['Lida', '✓✓', 'text-read']],
            [DeliveryStatus::DELIVERED, ['Entregue', '✓✓', '']],
            [DeliveryStatus::SENT, ['Enviada', '✓', '']],
            [DeliveryStatus::QUEUED, ['Aguardando conexão', '⏳', 'text-warn']],
            [null, ['Enviando', '…', '']],
        ];

        foreach ($cases as [$status, $tick]) {
            $this->assertSame($tick, $this->viewOf(['direction' => MessageDirection::OUT, 'delivery_status' => $status])->tick);
        }
    }

    public function test_texto_tem_hora_inline_e_localizacao_contato_e_visualizacao_unica_ficam_na_base(): void
    {
        $text = $this->viewOf(['body' => 'Oi']);
        $this->assertSame('inline', $text->timeMode);
        $this->assertTrue($text->hasText);

        foreach (['location', 'contact'] as $type) {
            $view = $this->viewOf(['type' => $type, 'body' => 'x']);
            $this->assertSame('below', $view->timeMode, $type);
            $this->assertFalse($view->hasText, $type);
        }

        $this->assertSame('below', $this->viewOf(['type' => 'view_once', 'body' => 'x', 'media_mime' => 'image/jpeg', 'media_ref' => 'ref'])->timeMode);
    }

    /** Caracterização do `timeMode` (tipo | mime | com arquivo | com corpo), fixada antes de o tipo da mídia virar `mediaKind`. */
    public function test_matriz_do_modo_da_hora_por_tipo_mime_arquivo_e_corpo(): void
    {
        $expected = [
            'text|-|1|0' => 'below',
            'text|-|1|1' => 'inline',
            'text|-|0|0' => 'below',
            'text|-|0|1' => 'inline',
            'text|image/jpeg|1|0' => 'below',
            'text|image/jpeg|1|1' => 'inline',
            'text|image/jpeg|0|0' => 'below',
            'text|image/jpeg|0|1' => 'inline',
            'text|image/webp|1|0' => 'pill',
            'text|image/webp|1|1' => 'inline',
            'text|image/webp|0|0' => 'below',
            'text|image/webp|0|1' => 'inline',
            'text|video/mp4|1|0' => 'below',
            'text|video/mp4|1|1' => 'inline',
            'text|video/mp4|0|0' => 'below',
            'text|video/mp4|0|1' => 'inline',
            'text|audio/ogg|1|0' => 'below',
            'text|audio/ogg|1|1' => 'inline',
            'text|audio/ogg|0|0' => 'below',
            'text|audio/ogg|0|1' => 'inline',
            'text|application/pdf|1|0' => 'below',
            'text|application/pdf|1|1' => 'inline',
            'text|application/pdf|0|0' => 'below',
            'text|application/pdf|0|1' => 'inline',
            'media|-|1|0' => 'card',
            'media|-|1|1' => 'inline',
            'media|-|0|0' => 'below',
            'media|-|0|1' => 'inline',
            'media|image/jpeg|1|0' => 'overlay',
            'media|image/jpeg|1|1' => 'inline',
            'media|image/jpeg|0|0' => 'below',
            'media|image/jpeg|0|1' => 'inline',
            'media|image/webp|1|0' => 'pill',
            'media|image/webp|1|1' => 'inline',
            'media|image/webp|0|0' => 'below',
            'media|image/webp|0|1' => 'inline',
            'media|video/mp4|1|0' => 'overlay',
            'media|video/mp4|1|1' => 'inline',
            'media|video/mp4|0|0' => 'below',
            'media|video/mp4|0|1' => 'inline',
            'media|audio/ogg|1|0' => 'audio',
            'media|audio/ogg|1|1' => 'inline',
            'media|audio/ogg|0|0' => 'below',
            'media|audio/ogg|0|1' => 'inline',
            'media|application/pdf|1|0' => 'card',
            'media|application/pdf|1|1' => 'inline',
            'media|application/pdf|0|0' => 'below',
            'media|application/pdf|0|1' => 'inline',
            'view_once|-|1|0' => 'below',
            'view_once|-|1|1' => 'below',
            'view_once|-|0|0' => 'below',
            'view_once|-|0|1' => 'below',
            'view_once|image/jpeg|1|0' => 'below',
            'view_once|image/jpeg|1|1' => 'below',
            'view_once|image/jpeg|0|0' => 'below',
            'view_once|image/jpeg|0|1' => 'below',
            'view_once|image/webp|1|0' => 'pill',
            'view_once|image/webp|1|1' => 'below',
            'view_once|image/webp|0|0' => 'below',
            'view_once|image/webp|0|1' => 'below',
            'view_once|video/mp4|1|0' => 'below',
            'view_once|video/mp4|1|1' => 'below',
            'view_once|video/mp4|0|0' => 'below',
            'view_once|video/mp4|0|1' => 'below',
            'view_once|audio/ogg|1|0' => 'below',
            'view_once|audio/ogg|1|1' => 'below',
            'view_once|audio/ogg|0|0' => 'below',
            'view_once|audio/ogg|0|1' => 'below',
            'view_once|application/pdf|1|0' => 'below',
            'view_once|application/pdf|1|1' => 'below',
            'view_once|application/pdf|0|0' => 'below',
            'view_once|application/pdf|0|1' => 'below',
            'location|-|1|0' => 'below',
            'location|-|1|1' => 'below',
            'location|-|0|0' => 'below',
            'location|-|0|1' => 'below',
            'location|image/jpeg|1|0' => 'below',
            'location|image/jpeg|1|1' => 'below',
            'location|image/jpeg|0|0' => 'below',
            'location|image/jpeg|0|1' => 'below',
            'location|image/webp|1|0' => 'pill',
            'location|image/webp|1|1' => 'below',
            'location|image/webp|0|0' => 'below',
            'location|image/webp|0|1' => 'below',
            'location|video/mp4|1|0' => 'below',
            'location|video/mp4|1|1' => 'below',
            'location|video/mp4|0|0' => 'below',
            'location|video/mp4|0|1' => 'below',
            'location|audio/ogg|1|0' => 'below',
            'location|audio/ogg|1|1' => 'below',
            'location|audio/ogg|0|0' => 'below',
            'location|audio/ogg|0|1' => 'below',
            'location|application/pdf|1|0' => 'below',
            'location|application/pdf|1|1' => 'below',
            'location|application/pdf|0|0' => 'below',
            'location|application/pdf|0|1' => 'below',
            'contact|-|1|0' => 'below',
            'contact|-|1|1' => 'below',
            'contact|-|0|0' => 'below',
            'contact|-|0|1' => 'below',
            'contact|image/jpeg|1|0' => 'below',
            'contact|image/jpeg|1|1' => 'below',
            'contact|image/jpeg|0|0' => 'below',
            'contact|image/jpeg|0|1' => 'below',
            'contact|image/webp|1|0' => 'pill',
            'contact|image/webp|1|1' => 'below',
            'contact|image/webp|0|0' => 'below',
            'contact|image/webp|0|1' => 'below',
            'contact|video/mp4|1|0' => 'below',
            'contact|video/mp4|1|1' => 'below',
            'contact|video/mp4|0|0' => 'below',
            'contact|video/mp4|0|1' => 'below',
            'contact|audio/ogg|1|0' => 'below',
            'contact|audio/ogg|1|1' => 'below',
            'contact|audio/ogg|0|0' => 'below',
            'contact|audio/ogg|0|1' => 'below',
            'contact|application/pdf|1|0' => 'below',
            'contact|application/pdf|1|1' => 'below',
            'contact|application/pdf|0|0' => 'below',
            'contact|application/pdf|0|1' => 'below',
        ];

        foreach ($expected as $key => $mode) {
            [$type, $mime, $file, $body] = explode('|', $key);
            $view = $this->viewOf([
                'type' => $type,
                'body' => $body === '1' ? 'x' : '',
                'media_mime' => $mime === '-' ? null : $mime,
                'media_ref' => $file === '1' ? 'ref' : null,
                'media_path' => null,
            ]);

            $this->assertSame($mode, $view->timeMode, $key);
        }
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function mediaKinds(): array
    {
        $media = fn (string $mime, array $extra = []) => ['type' => 'media', 'body' => '', 'media_mime' => $mime, 'media_ref' => 'ref', ...$extra];
        $none = ['media_ref' => null, 'media_path' => null];

        return [
            'texto' => [['type' => 'text', 'body' => 'Oi'], 'none'],
            'visualização única' => [['type' => 'view_once', 'body' => '', 'media_mime' => 'image/jpeg'], 'view_once'],
            'localização' => [['type' => 'location', 'body' => 'x'], 'location'],
            'contato' => [['type' => 'contact', 'body' => 'x'], 'contact'],
            'expirada' => [$media('image/jpeg', $none + ['media_purged_at' => now()]), 'expired'],
            'carregando' => [$media('image/jpeg', $none), 'pending'],
            'figurinha' => [$media('image/webp'), 'webp'],
            'figurinha sem arquivo' => [$media('image/webp', $none), 'pending'],
            'figurinha expirada' => [$media('image/webp', $none + ['media_purged_at' => now()]), 'expired'],
            'foto' => [$media('image/jpeg'), 'image'],
            'áudio' => [$media('audio/ogg'), 'audio'],
            'vídeo' => [$media('video/mp4'), 'video'],
            'documento' => [$media('application/pdf'), 'document'],
        ];
    }

    /** @param array<string, mixed> $attributes */
    #[DataProvider('mediaKinds')]
    public function test_o_tipo_da_midia_e_decidido_uma_vez(array $attributes, string $kind): void
    {
        $this->assertSame($kind, $this->viewOf($attributes)->mediaKind);
    }

    public function test_foto_e_video_sem_legenda_tem_hora_sobre_a_midia(): void
    {
        $this->assertSame('overlay', $this->viewOf($this->media('image/jpeg'))->timeMode);
        $this->assertSame('overlay', $this->viewOf($this->media('video/mp4'))->timeMode);
        $this->assertSame('inline', $this->viewOf($this->media('image/jpeg', ['body' => 'legenda']))->timeMode);
        $this->assertSame('below', $this->viewOf($this->media('image/jpeg', ['media_ref' => null, 'media_path' => null]))->timeMode);
        $this->assertSame('below', $this->viewOf($this->media('image/webp', ['quoted_snapshot' => ['body' => 'a']]))->timeMode);
    }

    public function test_audio_e_documento_com_arquivo_levam_a_hora_para_dentro(): void
    {
        $this->assertSame('audio', $this->viewOf($this->media('audio/ogg', ['media_ref' => null, 'media_path' => 'a.ogg']))->timeMode);
        $this->assertSame('audio', $this->viewOf($this->media('audio/ogg'))->timeMode);
        $this->assertSame('below', $this->viewOf($this->media('audio/ogg', ['media_ref' => null, 'media_path' => null]))->timeMode);
        $this->assertSame('card', $this->viewOf($this->media('application/pdf'))->timeMode);
        $this->assertSame('card', $this->viewOf($this->media('application/vnd.ms-excel'))->timeMode);
        $this->assertSame('below', $this->viewOf($this->media('application/pdf', ['media_ref' => null, 'media_path' => null]))->timeMode);
    }

    public function test_figurinha_simples_fica_sem_bolha_com_pilula(): void
    {
        $in = $this->viewOf($this->media('image/webp', ['direction' => MessageDirection::IN, 'origin' => MessageOrigin::CONTATO]));
        $this->assertTrue($in->sticker);
        $this->assertSame('pill', $in->timeMode);
        $this->assertFalse($in->tail);

        $out = $this->viewOf($this->media('image/webp', ['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'delivery_status' => DeliveryStatus::SENT]));
        $this->assertTrue($out->sticker);
    }

    public function test_figurinha_volta_para_a_bolha(): void
    {
        $cases = [
            'citação' => ['quoted_snapshot' => ['body' => 'a']],
            'apagada' => ['revoked_at' => now()],
            'legenda' => ['body' => 'x'],
            'falhou' => ['delivery_status' => DeliveryStatus::FAILED],
            'fila' => ['delivery_status' => DeliveryStatus::QUEUED],
            'celular' => ['origin' => MessageOrigin::FORA_DO_PAINEL],
            'bot' => ['origin' => MessageOrigin::BOT],
            'sem arquivo' => ['media_ref' => null, 'media_path' => null],
        ];

        foreach ($cases as $name => $extra) {
            $this->assertFalse($this->viewOf($this->media('image/webp', $extra))->sticker, $name);
        }
    }

    public function test_cauda_so_na_primeira_bolha_do_grupo(): void
    {
        $this->assertTrue($this->viewOf(['direction' => MessageDirection::IN])->tail);
        $this->assertFalse($this->viewOf(['direction' => MessageDirection::IN], continues: true)->tail);
        $this->assertFalse($this->viewOf(['origin' => MessageOrigin::FORA_DO_PAINEL])->tail);
        $this->assertFalse($this->viewOf($this->media('image/webp'))->tail);
    }

    public function test_setinha_flutua_sobre_midia_citacao_e_cartao(): void
    {
        $this->assertTrue($this->viewOf(['quoted_snapshot' => ['body' => 'a']])->menuOverMedia);
        $this->assertTrue($this->viewOf($this->media('image/jpeg'))->menuOverMedia);
        $this->assertTrue($this->viewOf(['type' => 'location'])->menuOverMedia);
        $this->assertFalse($this->viewOf()->menuOverMedia);
        $this->assertFalse($this->viewOf($this->media('image/jpeg', ['origin' => MessageOrigin::BOT]))->menuOverMedia);
        $this->assertFalse($this->viewOf(['origin' => MessageOrigin::FORA_DO_PAINEL, 'quoted_snapshot' => ['body' => 'a']])->menuOverMedia);
    }

    public function test_menu_e_nota_so_com_resposta_sem_apagada_e_fora_do_historico(): void
    {
        $on = $this->viewOf(replies: true);
        $this->assertTrue($on->hasMenu);
        $this->assertTrue($on->canNote);

        $this->assertFalse($this->viewOf(['revoked_at' => now()], replies: true)->hasMenu);
        $this->assertFalse($this->viewOf(replies: false)->hasMenu);

        $readonly = $this->viewOf(replies: true, readonly: true);
        foreach (['hasMenu', 'canReact', 'canEdit', 'canRevoke', 'canNote'] as $field) {
            $this->assertFalse($readonly->$field, $field);
        }

        $this->assertFalse($this->viewOf(['body' => ''], replies: true)->canNote);
        $this->assertFalse($this->viewOf(['type' => 'location'], replies: true)->canNote);
    }

    public function test_reenviar_segue_a_regra_do_servico_e_nao_depende_de_responder(): void
    {
        $me = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $failed = ['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $me->id, 'delivery_status' => DeliveryStatus::FAILED, 'wa_message_id' => null];

        $kind = fn (string $code, bool $readonly = false, array $extra = []) => $this->viewOf($extra + $failed + ['failure_code' => $code], viewer: $me, replies: false, readonly: $readonly)->resend;

        $this->assertSame(ResendTicketMessage::SAFE, $kind(SendFailure::EXPIRED));
        $this->assertSame(ResendTicketMessage::CONFIRM, $kind(SendFailure::UNKNOWN));
        $this->assertSame(ResendTicketMessage::NONE, $kind(SendFailure::RATE_LIMIT));
        $this->assertSame(ResendTicketMessage::NONE, $kind(SendFailure::EXPIRED, readonly: true));
        $this->assertSame(ResendTicketMessage::NONE, $kind(SendFailure::EXPIRED, extra: ['direction' => MessageDirection::IN]));
        $this->assertSame(ResendTicketMessage::NONE, $kind(SendFailure::EXPIRED, extra: ['delivery_status' => DeliveryStatus::SENT]));
    }

    /** @return array{0: User, 1: Ticket} */
    private function mine(): array
    {
        $me = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $me->id,
        ]);

        return [$me, $ticket];
    }

    /** @return list<Message> */
    private function matrix(Ticket $ticket, User $me): array
    {
        $other = User::factory()->create();
        $make = fn (array $a = []) => Message::factory()->for($ticket)->create(['wa_message_id' => strtoupper(bin2hex(random_bytes(6))), ...$a]);
        $mine = fn (array $a = []) => $make(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $me->id, 'type' => 'text', 'sent_at' => now(), ...$a]);

        return [
            $make(['sent_at' => now()->subMinutes(60)]),
            $make(['sent_at' => now()->subMinutes(59), 'direction' => MessageDirection::OUT, 'origin' => MessageOrigin::BOT, 'author_user_id' => null]),
            $make(['sent_at' => now()->subMinutes(58), 'direction' => MessageDirection::OUT, 'origin' => MessageOrigin::FORA_DO_PAINEL, 'author_user_id' => null]),
            $mine(),
            $mine(['sent_at' => now()->subMinutes(16)]),
            $mine(['sent_at' => now()->subHours(47)]),
            $mine(['sent_at' => now()->subHours(49)]),
            $mine(['type' => 'media', 'media_mime' => 'image/jpeg', 'media_ref' => 'r']),
            $make(['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $other->id, 'sent_at' => now()]),
            $mine(['revoked_at' => now()]),
            $mine(['wa_message_id' => null]),
        ];
    }

    /** @param list<Message> $messages */
    private function rows(array $messages, User $me): array
    {
        $collection = (new Collection($messages))->sortBy('sent_at')->values()->each(fn (Message $m) => $m->load(['ticket.channel', 'contact', 'author']));

        return array_values(array_filter(
            (new TranscriptTimeline)->build($collection, new Collection, 'America/Sao_Paulo', now(), $me),
            fn ($row) => $row->kind === 'message',
        ));
    }

    public function test_permissoes_iguais_as_da_policy(): void
    {
        [$me, $ticket] = $this->mine();
        $messages = $this->matrix($ticket, $me);

        $check = function (bool $expectAny) use ($me, $messages) {
            $any = false;
            foreach ($this->rows($messages, $me) as $row) {
                $m = $row->item->fresh()->load('ticket.channel');
                $v = $row->view;
                $this->assertSame($me->can('react', $m), $v->canReact, "react {$m->id}");
                $this->assertSame($me->can('edit', $m), $v->canEdit, "edit {$m->id}");
                $this->assertSame($me->can('revoke', $m), $v->canRevoke, "revoke {$m->id}");
                $this->assertSame($me->can('reply', $m) && $m->revoked_at === null, $v->hasMenu, "menu {$m->id}");
                $any = $any || $v->canReact || $v->canEdit || $v->canRevoke || $v->hasMenu;
            }
            $this->assertSame($expectAny, $any);
        };

        $check(true);

        $ticket->update(['status' => TicketStatus::ENCERRADO]);
        $check(false);

        $ticket->update(['status' => TicketStatus::EM_ATENDIMENTO]);
        $ticket->channel->update(['active' => false]);
        $check(false);
    }
}
