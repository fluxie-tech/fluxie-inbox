<?php

namespace Tests\Feature\Livewire;

use App\Enums\ChannelStatus;
use App\Enums\UserRole;
use App\Jobs\RecoverMessagesJob;
use App\Livewire\Settings\ChannelCard;
use App\Models\Channel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class RecoverMessagesCardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeTime();
        Queue::fake();
    }

    private function card(Channel $channel): Testable
    {
        return Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(ChannelCard::class, ['channel' => $channel]);
    }

    public function test_recuperar_despacha_o_job_com_aviso_sempre(): void
    {
        $channel = Channel::factory()->connected()->create();

        $this->card($channel)->set('recoverHours', 6)->call('recover')->assertSee('Recuperação pedida')->assertSee('reaproveitada');

        Queue::assertPushed(RecoverMessagesJob::class, fn (RecoverMessagesJob $job): bool => $job->channelId === $channel->id
            && $job->manual
            && $job->from->equalTo(now()->subHours(6))
            && $job->to->equalTo(now()));
    }

    public function test_poll_sem_recuperacao_pedida_nao_consome_o_resultado_nem_muda_o_aviso(): void
    {
        $channel = Channel::factory()->connected()->create();
        Cache::put(RecoverMessagesJob::resultKey($channel->id), 3, 600);

        $this->card($channel)->call('checkRecoverResult')->assertSet('recoverPending', false)->assertSet('recoverNotice', '');

        $this->assertTrue(Cache::has(RecoverMessagesJob::resultKey($channel->id)), 'o resultado fica para quem pediu');
    }

    public function test_card_mostra_o_resultado_da_rodada_manual_quando_o_job_termina(): void
    {
        $channel = Channel::factory()->connected()->create();
        $card = $this->card($channel)->call('recover')->assertDontSee('Nenhuma mensagem nova');

        Cache::put(RecoverMessagesJob::resultKey($channel->id), 0, 600);

        $card->call('checkRecoverResult')->assertSee('Nenhuma mensagem nova para recuperar.')->assertDontSee('Recuperação pedida');
    }

    public function test_card_com_mensagens_recuperadas_avisa_a_conclusao(): void
    {
        $channel = Channel::factory()->connected()->create();
        $card = $this->card($channel)->call('recover');

        Cache::put(RecoverMessagesJob::resultKey($channel->id), 3, 600);

        $card->call('checkRecoverResult')->assertSee('Recuperação concluída');
    }

    public function test_resultado_velho_de_outra_rodada_nao_vale_para_o_novo_pedido(): void
    {
        $channel = Channel::factory()->connected()->create();
        Cache::put(RecoverMessagesJob::resultKey($channel->id), 0, 600);

        $this->card($channel)->call('recover')->call('checkRecoverResult')
            ->assertSee('Recuperação pedida')->assertDontSee('Nenhuma mensagem nova');
    }

    public function test_sem_resposta_em_2_minutos_o_card_para_de_esperar(): void
    {
        $card = $this->card(Channel::factory()->connected()->create())->call('recover');

        $this->travelTo(now()->addSeconds(119));
        $card->call('checkRecoverResult')->assertSee('Recuperação pedida')->assertSet('recoverPending', true);

        $this->travelTo(now()->addSeconds(2));
        $card->call('checkRecoverResult')->assertSee('Sem resposta da recuperação ainda. Se chegar mensagem, o sino avisa.')
            ->assertDontSee('Recuperação pedida')->assertSet('recoverPending', false);
    }

    public function test_o_estado_do_poll_nao_muda_pelo_cliente(): void
    {
        $card = $this->card(Channel::factory()->connected()->create());

        foreach (['recoverPending' => true, 'recoverAskedAt' => 1] as $property => $value) {
            try {
                $card->set($property, $value);
                $this->fail($property.' aceitou mudança do cliente');
            } catch (CannotUpdateLockedPropertyException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_janela_padrao_e_de_24_horas(): void
    {
        $channel = Channel::factory()->connected()->create();

        $this->card($channel)->call('recover');

        Queue::assertPushed(RecoverMessagesJob::class, fn (RecoverMessagesJob $job): bool => $job->from->equalTo(now()->subHours(24)));
    }

    public function test_janela_invalida_e_recusada(): void
    {
        $channel = Channel::factory()->connected()->create();

        $this->card($channel)->set('recoverHours', 5)->call('recover')->assertHasErrors(['recoverHours']);

        Queue::assertNotPushed(RecoverMessagesJob::class);
    }

    public function test_canal_desconectado_nao_mostra_o_botao_nem_despacha(): void
    {
        $channel = Channel::factory()->create(['status' => ChannelStatus::STOPPED]);

        $this->card($channel)->call('recover');

        Queue::assertNotPushed(RecoverMessagesJob::class);
    }

    public function test_segundo_pedido_com_a_recuperacao_pendente_e_ignorado(): void
    {
        $channel = Channel::factory()->connected()->create();

        $card = $this->card($channel)->call('recover');
        $asked = $card->get('recoverAskedAt');

        $this->travel(5)->seconds();
        $card->call('recover')->assertSet('recoverAskedAt', $asked);

        Queue::assertPushed(RecoverMessagesJob::class, 1);
    }
}
