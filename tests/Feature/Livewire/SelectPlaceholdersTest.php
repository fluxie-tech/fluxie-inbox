<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Inbox\NewConversation;
use App\Livewire\Settings\QuickReplies;
use App\Models\Channel;
use App\Models\Sector;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

use function preg_quote;

/** O texto de instrução dos seletores (Nova conversa) é só placeholder: o navegador não deixa escolher. */
class SelectPlaceholdersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $sector = Sector::factory()->create(['name' => 'Vendas']);
        $this->admin->sectors()->attach($sector);
    }

    private function assertDisabledOption(string $text, string $html): void
    {
        $this->assertMatchesRegularExpression('/<option(?=[^>]*\bdisabled\b)(?=[^>]*\bselected\b)[^>]*>\s*'.preg_quote($text, '/').'/', $html);
    }

    private function assertChoosableOption(string $text, string $html): void
    {
        $this->assertMatchesRegularExpression('/<option(?![^>]*disabled)[^>]*value=""[^>]*>\s*'.preg_quote($text, '/').'/', $html);
    }

    public function test_nova_conversa_nao_deixa_escolher_o_texto_de_canal_e_setor(): void
    {
        Channel::factory()->connected()->create(['waha_session' => 'outro']);
        $this->admin->sectors()->attach(Sector::factory()->create(['name' => 'Suporte']));

        $html = Livewire::actingAs($this->admin)->test(NewConversation::class)->dispatch('start-conversation')->html();

        $this->assertDisabledOption('Escolha o canal', $html);
        $this->assertDisabledOption('Escolha o setor', $html);
    }

    public function test_todos_os_setores_das_respostas_rapidas_segue_escolhivel(): void
    {
        $html = Livewire::actingAs($this->admin)->test(QuickReplies::class)->call('newReply')->html();

        $this->assertChoosableOption('Todos os setores', $html);
    }
}
