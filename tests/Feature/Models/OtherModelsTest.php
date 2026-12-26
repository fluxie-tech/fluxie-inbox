<?php

namespace Tests\Feature\Models;

use App\Enums\TagColor;
use App\Enums\UpdateStatus;
use App\Models\SystemUpdate;
use App\Models\Tag;
use App\Models\User;
use App\Support\TagList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OtherModelsTest extends TestCase
{
    use RefreshDatabase;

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

    /** @return array<string, array{string, string}> */
    public static function nomes(): array
    {
        return [
            'minúsculas' => ['ana lima', 'AL'],
            'um nome' => ['Maria', 'M'],
            'três nomes: o primeiro e o último' => ['Ana Maria Souza', 'AS'],
        ];
    }

    #[DataProvider('nomes')]
    public function test_iniciais_sao_a_primeira_e_a_ultima(string $name, string $initials): void
    {
        $this->assertSame($initials, (new User(['name' => $name]))->initials());
    }
}
