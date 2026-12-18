<?php

namespace App\Livewire\Settings\Concerns;

use App\Jobs\ImportHistoryJob;
use App\Jobs\RecoverMessagesJob;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;

use function is_numeric;

/**
 * As duas ações do cartão do canal que puxam mensagens do WhatsApp para dentro do sistema: recuperar uma janela de horas e
 * importar os últimos dias. Usa `channel` do componente. A recuperação manual deixa o resultado na chave de cache
 * `RecoverMessagesJob::resultKey`; o cartão a lê no poll (`checkRecoverResult`) e desiste depois de 2 min sem resposta.
 */
trait RecoversHistory
{
    /** Janela, em horas, da recuperação manual de mensagens. */
    public int $recoverHours = 24;

    public ?string $recoverNotice = null;

    /** A rodada manual foi pedida e o job ainda não deixou o resultado: o cartão consulta de tempos em tempos. */
    #[Locked]
    public bool $recoverPending = false;

    /** Instante (timestamp) do pedido da recuperação manual, para o poll desistir. */
    #[Locked]
    public int $recoverAskedAt = 0;

    public ?string $importNotice = null;

    /** Dias que o botão "Importar agora" traz (o campo `backfillDays` é só da primeira conexão). */
    public int $importDays = 5;

    /**
     * Importa o histórico dos últimos `importDays` dias de novo (a importação da primeira conexão roda uma vez só).
     * Idempotente: o que já existe é ignorado. O resultado chega pelo sino.
     */
    public function importNow(): void
    {
        $this->reset('importNotice');
        $this->validate(['importDays' => ['required', Rule::in([1, 5, 15, 30])]], ['importDays.in' => 'Escolha uma das opções.']);
        $this->channel->refresh();

        if (! $this->channel->active || ! $this->channel->isConnected()) {
            return;
        }

        $this->channel->forceFill(['backfill_days' => $this->importDays, 'backfill_last_run_at' => now()])->save();
        ImportHistoryJob::dispatch($this->channel->id);

        $this->importNotice = 'Importação pedida. Se já houver uma em andamento neste canal, ela é reaproveitada. O resultado aparece no sino.';
    }

    /** Puxa de novo as mensagens da janela escolhida; repetir não duplica nada. O resultado chega pelo sino. */
    public function recover(): void
    {
        // Segundo clique com o primeiro pedido ainda esperando resultado: nada a refazer.
        if ($this->recoverPending) {
            return;
        }

        $this->reset('recoverNotice');
        $this->validate(['recoverHours' => ['required', Rule::in([1, 6, 24, 72])]], ['recoverHours.in' => 'Escolha uma das janelas da lista.']);
        $this->channel->refresh();

        if (! $this->channel->active || ! $this->channel->isConnected()) {
            return;
        }

        // Resultado de uma rodada anterior não vale para este pedido.
        Cache::forget(RecoverMessagesJob::resultKey($this->channel->id));
        RecoverMessagesJob::dispatch($this->channel->id, now()->subHours($this->recoverHours)->toImmutable(), now()->toImmutable(), manual: true);

        $this->recoverNotice = 'Recuperação pedida. Se já houver uma em andamento neste canal, ela é reaproveitada. O resultado aparece aqui, ou no sino se houver mensagens.';
        $this->recoverPending = true;
        $this->recoverAskedAt = now()->getTimestamp();
    }

    /** Chamado pelo poll: troca o aviso de "pedida" pelo resultado que o job deixou (com 0 mensagens o sino não avisa). */
    public function checkRecoverResult(): void
    {
        if (! $this->recoverPending) {
            return;
        }

        // O Redis devolve o número como texto; o que não for número é "sem resultado".
        $raw = Cache::pull(RecoverMessagesJob::resultKey($this->channel->id));
        $messages = is_numeric($raw) ? (int) $raw : null;

        if ($messages !== null) {
            $this->recoverPending = false;
            $this->recoverNotice = $messages === 0 ? 'Nenhuma mensagem nova para recuperar.' : 'Recuperação concluída. O resultado está no sino.';
        } elseif (now()->getTimestamp() - $this->recoverAskedAt >= 120) {
            $this->recoverPending = false;
            $this->recoverNotice = 'Sem resposta da recuperação ainda. Se chegar mensagem, o sino avisa.';
        }
    }
}
