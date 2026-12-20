<?php

namespace Tests\Feature\Setup;

use App\Models\Sector;
use App\Models\Tag;
use App\Models\User;
use App\Models\Workflow;
use App\Services\Bot\DefaultWorkflow;
use App\Services\Bot\InvalidFlowException;
use App\Services\Bot\WorkflowPublisher;
use App\Services\Bot\WorkflowTemplates;
use App\Services\Setup\ApplySegment;
use App\Services\Setup\DefaultSectors;
use App\Services\Setup\DefaultTags;
use App\Services\Setup\SetupState;
use App\Settings\SettingStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class ApplySegmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_distribuidora_cria_setores_etiquetas_e_atendimento_padrao_publicado(): void
    {
        $admin = User::factory()->admin()->create();

        app(ApplySegment::class)(ApplySegment::DISTRIBUIDORA, $admin);

        $this->assertSame(5, Sector::query()->count());
        $this->assertSame(15, Tag::query()->count());
        $workflow = Workflow::query()->where('name', DefaultWorkflow::NAME)->sole();
        $this->assertSame(1, $workflow->versions()->count());
        $this->assertSame('distribuidora', SetupState::segment());
        $this->assertSame('canal', SetupState::step());
    }

    public function test_em_branco_nao_cria_nada_e_grava_as_marcas(): void
    {
        $admin = User::factory()->admin()->create();

        app(ApplySegment::class)(ApplySegment::EM_BRANCO, $admin);

        $this->assertSame(0, Sector::query()->count());
        $this->assertSame(0, Tag::query()->count());
        $this->assertSame(0, Workflow::query()->count());
        $this->assertTrue(SettingStore::get(DefaultSectors::MARK));
        $this->assertTrue(SettingStore::get(DefaultTags::MARK));
        $this->assertSame('em_branco', SetupState::segment());
        $this->assertSame('canal', SetupState::step());
    }

    public function test_segunda_chamada_nao_duplica(): void
    {
        $admin = User::factory()->admin()->create();

        app(ApplySegment::class)(ApplySegment::DISTRIBUIDORA, $admin);
        app(ApplySegment::class)(ApplySegment::DISTRIBUIDORA, $admin);

        $this->assertSame(5, Sector::query()->count());
        $this->assertSame(15, Tag::query()->count());
        $this->assertSame(1, Workflow::query()->count());
        $this->assertSame(1, Workflow::query()->firstOrFail()->versions()->count());
    }

    public function test_falha_no_meio_desfaz_tudo(): void
    {
        $admin = User::factory()->admin()->create();
        $real = app(WorkflowPublisher::class);
        $this->mock(WorkflowPublisher::class, function ($mock) use ($real): void {
            $mock->shouldReceive('create')->andReturnUsing(fn (...$args) => $real->create(...$args));
            $mock->shouldReceive('publish')->andThrow(new InvalidFlowException(['x']));
        });

        try {
            app(ApplySegment::class)(ApplySegment::DISTRIBUIDORA, $admin);
            $this->fail('Esperava InvalidFlowException.');
        } catch (InvalidFlowException) {
        }

        $this->assertSame(0, Sector::query()->count());
        $this->assertSame(0, Tag::query()->count());
        $this->assertSame(0, Workflow::query()->count());
        $this->assertNull(SetupState::segment());
        $this->assertFalse(DefaultSectors::isLoaded());
    }

    public function test_segmento_desconhecido_e_recusado(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(ApplySegment::class)('outro', User::factory()->admin()->create());
    }

    public function test_segmento_desconhecido_e_recusado_mesmo_com_um_segmento_ja_aplicado(): void
    {
        $admin = User::factory()->admin()->create();
        app(ApplySegment::class)(ApplySegment::EM_BRANCO, $admin);

        try {
            app(ApplySegment::class)('outro', $admin);
            $this->fail('Esperava InvalidArgumentException.');
        } catch (InvalidArgumentException) {
        }

        $this->assertSame('em_branco', SetupState::segment());
    }

    public function test_segmento_ja_aplicado_nao_muda_com_outra_escolha(): void
    {
        $admin = User::factory()->admin()->create();
        app(ApplySegment::class)(ApplySegment::EM_BRANCO, $admin);

        app(ApplySegment::class)(ApplySegment::DISTRIBUIDORA, $admin);

        $this->assertSame('em_branco', SetupState::segment());
        $this->assertSame(0, Sector::query()->count());
        $this->assertSame(0, Workflow::query()->count());
    }

    public function test_atendimento_padrao_que_ja_existe_e_aproveitado_e_nao_duplicado(): void
    {
        $admin = User::factory()->admin()->create();
        $existing = app(WorkflowPublisher::class)->create(DefaultWorkflow::NAME, $admin, WorkflowTemplates::STANDARD);

        app(ApplySegment::class)(ApplySegment::DISTRIBUIDORA, $admin);

        $this->assertSame([$existing->id], Workflow::query()->pluck('id')->all());
        $this->assertSame(1, $existing->versions()->count());
    }
}
