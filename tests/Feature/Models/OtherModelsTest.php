<?php

namespace Tests\Feature\Models;

use App\Enums\MessageDirection;
use App\Enums\TagColor;
use App\Enums\UpdateStatus;
use App\Models\CloseReason;
use App\Models\Message;
use App\Models\SystemUpdate;
use App\Models\Tag;
use App\Models\User;
use App\Services\Update\OpenUpdate;
use App\Support\TagList;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OtherModelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_atualizacao_aberta_e_a_mais_recente_entre_as_que_nao_terminaram(): void
    {
        $this->assertNull(OpenUpdate::current());

        foreach ([UpdateStatus::Concluida, UpdateStatus::Falhou, UpdateStatus::Revertida] as $status) {
            SystemUpdate::query()->create(['status' => $status, 'from_version' => 'v1', 'to_version' => 'v2']);
        }
        $this->assertNull(OpenUpdate::current());

        $antiga = SystemUpdate::query()->create(['status' => UpdateStatus::Backup, 'from_version' => 'v1', 'to_version' => 'v2']);
        $nova = SystemUpdate::query()->create(['status' => UpdateStatus::Aplicando, 'from_version' => 'v1', 'to_version' => 'v3']);
        SystemUpdate::query()->create(['status' => UpdateStatus::Concluida, 'from_version' => 'v1', 'to_version' => 'v4']);

        $this->assertTrue($nova->is(OpenUpdate::current()));
        $this->assertNull(OpenUpdate::start(null, 'v1', 'v5'));
        $nova->delete();
        $antiga->delete();
        $started = OpenUpdate::start(null, 'v1', 'v5');
        $this->assertSame(UpdateStatus::Conferindo, $started?->status);
    }

    public function test_mover_confere_o_estado_gravado_e_so_troca_a_mensagem_quando_vem_outra(): void
    {
        $update = SystemUpdate::query()->create(['status' => UpdateStatus::Conferindo, 'from_version' => 'v1', 'to_version' => 'v2', 'message' => 'antiga']);
        $stale = SystemUpdate::query()->findOrFail($update->id);
        // Outro processo já mexeu: a linha está em Aplicando, e os objetos ainda lembram Conferindo.
        SystemUpdate::query()->whereKey($update->id)->update(['status' => UpdateStatus::Aplicando->value]);

        $this->assertFalse($stale->moveTo(UpdateStatus::Reiniciando));
        $this->assertTrue($update->moveTo(UpdateStatus::Reiniciando, null, UpdateStatus::Aplicando));
        $this->assertSame('antiga', $update->message);

        $this->assertTrue($update->moveTo(UpdateStatus::Falhou, 'nova'));
        $this->assertSame('nova', $update->message);
        $this->assertNotNull($update->finished_at);
    }

    public function test_etiquetas_ordenam_sem_acento_nem_caixa_e_mostram_id_nome_e_cor(): void
    {
        $zebra = Tag::factory()->create(['name' => 'Zebra', 'color' => TagColor::AZUL]);
        $agil = Tag::factory()->create(['name' => 'Ágil', 'color' => TagColor::ROSA]);
        $bola = Tag::factory()->create(['name' => 'bola', 'color' => TagColor::CEU]);
        $tags = Tag::query()->get();

        $this->assertSame([$agil->id, $bola->id, $zebra->id], TagList::sortedByName($tags)->pluck('id')->all());
        $this->assertSame([[$agil->id, 'Ágil', 'rosa'], [$bola->id, 'bola', 'ceu'], [$zebra->id, 'Zebra', 'azul']], TagList::visible(TagList::sortedByName($tags)));
    }

    public function test_mensagem_sem_contato_carregado_nao_tem_id_completo_para_o_waha(): void
    {
        $message = (new Message)->forceFill(['wa_message_id' => '3EB0ABC', 'direction' => MessageDirection::IN])->setRelation('contact', null);

        $this->assertNull($message->fullWaId());
    }

    public function test_motivo_de_encerramento_converte_os_booleanos(): void
    {
        $reason = new CloseReason(['name' => 'Resolvido', 'requires_summary' => 1, 'active' => 0]);

        $this->assertTrue($reason->requires_summary);
        $this->assertFalse($reason->active);
    }

    public function test_motivos_ativos_vem_na_ordem_da_posicao_e_depois_do_id(): void
    {
        $c = CloseReason::query()->create(['name' => 'C', 'position' => 2, 'active' => true]);
        $a = CloseReason::query()->create(['name' => 'A', 'position' => 1, 'active' => true]);
        $b = CloseReason::query()->create(['name' => 'B', 'position' => 1, 'active' => true]);
        $inativo = CloseReason::query()->create(['name' => 'Inativo', 'position' => 0, 'active' => false]);

        $this->assertSame([$a->id, $b->id, $c->id], CloseReason::query()->whereKey([$a->id, $b->id, $c->id, $inativo->id])->active()->ordered()->pluck('id')->all());
    }

    public function test_email_verificado_e_data(): void
    {
        $user = User::factory()->create(['email_verified_at' => '2026-12-19 10:00:00']);

        $this->assertInstanceOf(CarbonInterface::class, $user->fresh()?->email_verified_at);
    }

    public function test_so_15_e_60_minutos_calam_o_alerta_critico(): void
    {
        $user = User::factory()->create();

        $this->assertFalse($user->muteCriticalFor(30));
        $this->assertNull($user->fresh()?->alert_settings);
        $this->assertTrue($user->muteCriticalFor(15));
        $this->assertNotNull($user->fresh()?->alert_settings['mute_critical_until'] ?? null);
    }

    /** @return array<string, array{string, string}> */
    public static function nomes(): array
    {
        return [
            'dois nomes' => ['Ana Lima', 'AL'],
            'minúsculas' => ['ana lima', 'AL'],
            'um nome' => ['Maria', 'M'],
            'três nomes: o primeiro e o último' => ['Ana Maria Souza', 'AS'],
            'quatro nomes' => ['Ana Beatriz Maria Souza', 'AS'],
        ];
    }

    #[DataProvider('nomes')]
    public function test_iniciais_sao_a_primeira_e_a_ultima(string $name, string $initials): void
    {
        $this->assertSame($initials, (new User(['name' => $name]))->initials());
    }
}
