<?php

namespace Tests\Feature\Inbox;

use App\Jobs\ResolveMessageMediaJob;
use App\Models\Channel;
use App\Models\Message;
use App\Models\WahaEvent;
use App\Services\Inbox\IngestMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

use function uniqid;

class HdMediaTest extends TestCase
{
    use RefreshDatabase;

    private const PEER = '5516997524950@c.us';

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->channel = Channel::factory()->connected()->create(['waha_session' => 'main']);
    }

    /** @param  array<string, mixed>  $message */
    private function ingest(string $id, array $message, bool $fromMe = false, string $event = 'message'): ?Message
    {
        $wahaEvent = WahaEvent::create([
            'waha_event_id' => 'evt_'.uniqid(),
            'channel_id' => $this->channel->id,
            'event' => $event,
            'session' => 'main',
            'payload' => ['event' => $event, 'session' => 'main', 'payload' => [
                'id' => $id,
                'from' => self::PEER,
                'to' => self::PEER,
                'fromMe' => $fromMe,
                'body' => '',
                'timestamp' => 1_793_000_000,
                'hasMedia' => true,
                'media' => ['filename' => null, 'mimetype' => 'video/mp4'],
                '_data' => ['Message' => $message],
            ]],
            'received_at' => now(),
        ]);

        return app(IngestMessage::class)($wahaEvent);
    }

    /** @return array<string, mixed> */
    private function child(int $type, string $kind): array
    {
        return [
            'associatedChildMessage' => ['message' => [$kind => ['mimetype' => 'video/mp4']]],
            'messageContextInfo' => ['messageAssociation' => [
                'associationType' => $type,
                'parentMessageKey' => ['remoteJID' => 'x@lid', 'fromMe' => true, 'ID' => 'NORMAL'],
            ]],
        ];
    }

    public function test_a_versao_normal_grava_e_a_filha_hd_de_video_nao_vira_bolha(): void
    {
        $this->assertNotNull($this->ingest('false_'.self::PEER.'_NORMAL', ['videoMessage' => ['mimetype' => 'video/mp4']]));
        Queue::assertPushed(ResolveMessageMediaJob::class, 1);

        $this->assertNull($this->ingest('false_'.self::PEER.'_HD', $this->child(5, 'videoMessage')));

        $this->assertSame(1, Message::query()->count());
        Queue::assertPushed(ResolveMessageMediaJob::class, 1);
    }

    public function test_a_filha_hd_de_foto_nao_vira_bolha(): void
    {
        $this->assertNull($this->ingest('false_'.self::PEER.'_HD', $this->child(10, 'imageMessage')));

        $this->assertSame(0, Message::query()->count());
        Queue::assertNothingPushed();
    }

    public function test_a_filha_hd_enviada_pelo_celular_tambem_e_ignorada(): void
    {
        $this->assertNull($this->ingest('true_'.self::PEER.'_HD', $this->child(5, 'videoMessage'), true, 'message.any'));

        $this->assertSame(0, Message::query()->count());
    }

    public function test_album_continua_gravando(): void
    {
        $this->assertNotNull($this->ingest('false_'.self::PEER.'_ALB', $this->child(1, 'imageMessage')));

        $this->assertSame(1, Message::query()->count());
    }

    public function test_a_filha_hd_com_chaves_em_pascal_case_tambem_e_ignorada(): void
    {
        $this->assertNull($this->ingest('false_'.self::PEER.'_HD', [
            'AssociatedChildMessage' => ['Message' => ['VideoMessage' => ['mimetype' => 'video/mp4']]],
            'MessageContextInfo' => ['MessageAssociation' => ['AssociationType' => 5]],
        ]));

        $this->assertSame(0, Message::query()->count());
    }

    public function test_a_filha_hd_com_o_tipo_em_texto_tambem_e_ignorada(): void
    {
        $child = $this->child(10, 'imageMessage');
        $child['messageContextInfo']['messageAssociation']['associationType'] = '10';

        $this->assertNull($this->ingest('false_'.self::PEER.'_HD', $child));

        $this->assertSame(0, Message::query()->count());
    }
}
