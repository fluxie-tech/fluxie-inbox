<?php

namespace Tests\Feature\Livewire;

use App\Enums\ChannelStatus;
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
        return Livewire::actingAs(User::factory()->admin()->create())->test(ChannelCard::class, ['channel' => $channel]);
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

    public function test_recuperacao_automatica_na_fila_nao_engole_a_manual(): void
    {
        $channel = Channel::factory()->connected()->create();
        $channel->update(['status' => ChannelStatus::STOPPED]);
        $this->travel(10)->minutes();
        $channel->update(['status' => ChannelStatus::WORKING]);

        $this->card($channel)->set('recoverHours', 72)->call('recover');
        // Outra aba pede a mesma janela com a primeira ainda na fila: é reaproveitada.
        $this->card($channel)->set('recoverHours', 72)->call('recover');

        $this->assertSame([[false, 20], [true, 72 * 60]], Queue::pushed(RecoverMessagesJob::class)
            ->map(fn (RecoverMessagesJob $job): array => [$job->manual, (int) $job->from->diffInMinutes($job->to)])->values()->all());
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

        $this->card($channel)->set('recoverHours', 5)->call('recover')->assertHasErrors(['recoverHours'])->assertSee('Escolha uma das janelas da lista.');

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

    public function test_so_as_janelas_da_lista_valem_e_cada_pedido_limpa_o_aviso_anterior(): void
    {
        $channel = Channel::factory()->connected()->create();
        $card = $this->card($channel);

        foreach ([1, 6, 24, 72] as $horas) {
            $card->set('recoverHours', $horas)->call('recover')->assertHasNoErrors()->assertSee('Recuperação pedida');

            // O job deixa o resultado (o Redis devolve texto) e o aviso de "pedida" dá lugar ao de conclusão.
            Cache::put(RecoverMessagesJob::resultKey($channel->id), '2', 600);
            $card->call('checkRecoverResult')->assertSet('recoverPending', false)->assertSee('Recuperação concluída');
        }

        Queue::assertPushed(RecoverMessagesJob::class, 4);

        foreach ([0, 2, 5, 7, 23, 25, 71, 73] as $horas) {
            $card->set('recoverHours', $horas)->call('recover')->assertHasErrors('recoverHours')->assertSet('recoverNotice', null);
        }

        Queue::assertPushed(RecoverMessagesJob::class, 4);
    }

    public function test_pedido_lê_o_estado_atual_do_canal_e_o_resultado_zero_fecha_a_espera(): void
    {
        $channel = Channel::factory()->create(['status' => ChannelStatus::STOPPED]);
        $card = $this->card($channel);
        $channel->forceFill(['status' => ChannelStatus::WORKING])->save();

        $card->call('recover')->assertSet('recoverPending', true);
        Queue::assertPushed(RecoverMessagesJob::class, 1);

        Cache::put(RecoverMessagesJob::resultKey($channel->id), '0', 600);
        $card->call('checkRecoverResult')->assertSet('recoverPending', false)->assertSee('Nenhuma mensagem nova para recuperar.');

        // Canal que caiu depois: o pedido não despacha e o aviso anterior some.
        $channel->forceFill(['status' => ChannelStatus::STOPPED])->save();
        $card->call('recover')->assertSet('recoverNotice', null)->assertSet('recoverPending', false);
        Queue::assertPushed(RecoverMessagesJob::class, 1);
    }

    public function test_no_segundo_120_a_espera_acaba(): void
    {
        $card = $this->card(Channel::factory()->connected()->create())->call('recover');

        $this->travelTo(now()->addSeconds(120));

        $card->call('checkRecoverResult')->assertSet('recoverPending', false)->assertSee('Sem resposta da recuperação ainda.');
    }
}
