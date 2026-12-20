<?php

namespace App\Livewire\Settings;

use App\Enums\AuditAction;
use App\Enums\TicketStatus;
use App\Livewire\Settings\Concerns\RecoversHistory;
use App\Models\Channel;
use App\Services\Audit\Auditor;
use App\Services\Waha\ChannelLink;
use App\Services\Waha\ChannelSession;
use App\Services\Waha\WahaRequestException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Throwable;

use function in_array;
use function preg_match;
use function preg_replace;
use function trim;

/**
 * Um número de WhatsApp na tela de Canais: conexão, QR, pareamento e texto de teste.
 * `alerts-refresh` (o tempo real reconectou): redesenha e relê o canal, e o poll volta se ele não estiver WORKING (o `channel.status`
 * pode ter se perdido na queda do websocket).
 */
#[On('alerts-refresh')]
class ChannelCard extends Component
{
    use RecoversHistory;

    public Channel $channel;

    /** Primeiros passos: só o nome, o QR e o estado, sem o resto do cartão de Canais. */
    #[Locked]
    public bool $compact = false;

    private const ACTIONS = ['disconnect', 'deactivate', 'delete-session', 'delete-channel'];

    /** Um relatório por canal e tipo de erro a cada 5 minutos (ver `fail`). */
    private const REPORTS_PER_WINDOW = 1;

    public ?string $qr = null;

    /** O texto cru do QR, para o navegador desenhar com a logo; `qr` (PNG do WAHA) é o fallback. */
    public ?string $qrValue = null;

    /** Depois de uma falha no desenho do navegador, o cartão fica na imagem do WAHA. */
    public bool $preferPng = false;

    public ?string $confirming = null;

    public bool $sessionMissing = false;

    public ?string $errorMessage = null;

    public string $channelName = '';

    public string $authMethod = 'qr';

    public string $pairingPhone = '';

    public ?string $pairingCode = null;

    public bool $backfill = false;

    public int $backfillDays = 5;

    public string $testPhone = '';

    public string $testText = 'Teste do painel de atendimento';

    public ?string $sentMessage = null;

    /** Vale para abrir o cartão e para toda ação dele, as de agora e as que vierem: a rota já exige admin, e esta é a segunda barreira. */
    public function booted(): void
    {
        $this->authorize('admin');
    }

    public function mount(Channel $channel): void
    {
        $this->channel = $channel;
        $this->channelName = $channel->name;
    }

    public function connect(ChannelLink $link): void
    {
        $this->reset('errorMessage', 'sentMessage');

        // Desativado só volta por Reativar; uma aba antiga ainda pode mostrar o botão de conectar.
        if (! $this->channel->active) {
            return;
        }

        $this->validate([
            'backfillDays' => $this->backfill
                ? ['required', 'integer', 'min:1', 'max:30']
                : [],
        ], ['backfillDays.max' => 'No máximo 30 dias.']);

        $this->channel->backfill_days = $this->backfill ? $this->backfillDays : 0;
        $this->channel->save();

        try {
            $link->start($this->channel);
        } catch (Throwable $exception) {
            $this->fail($exception);
        }
    }

    public function rename(): void
    {
        $this->validate(['channelName' => ['required', 'string', 'max:60']]);

        $this->channel->update(['name' => trim($this->channelName)]);
    }

    public function disconnect(ChannelLink $link): void
    {
        $this->reset('errorMessage', 'qr', 'pairingCode', 'confirming');

        try {
            $link->stop($this->channel);
        } catch (Throwable $exception) {
            $this->fail($exception);
        }
    }

    /** Pede a confirmação (com a contagem de tickets abertos) antes de uma ação que derruba o atendimento do canal. */
    public function ask(string $action): void
    {
        $this->confirming = in_array($action, self::ACTIONS, true) ? $action : null;
    }

    public function cancel(): void
    {
        $this->confirming = null;
    }

    /**
     * Apaga a sessão no WAHA e marca o canal como desligado de propósito: sem alerta de queda e sem resposta nos tickets dele.
     * Delete, e não stop nem logout: com WAHA_WORKER_RESTART_SESSIONS=true o WAHA religa toda sessão STOPPED ao reiniciar, e uma
     * sessão rodando que sofre logout reinicia em QR. O delete também desloga e desvincula o aparelho.
     */
    public function deactivate(ChannelLink $link): void
    {
        $this->reset('errorMessage', 'qr', 'qrValue', 'pairingCode', 'confirming');

        try {
            $link->deactivate($this->channel);
        } catch (Throwable $exception) {
            $this->fail($exception);
        }
    }

    /** O canal volta a valer e a sessão inicia: o aparelho foi desvinculado, então aparece o QR para ler de novo. */
    public function reactivate(ChannelLink $link): void
    {
        $this->reset('errorMessage');
        $this->channel->update(['active' => true]);

        try {
            $link->start($this->channel);
        } catch (Throwable $exception) {
            $this->fail($exception);
        }
    }

    /** Remove a sessão no WAHA. O canal e os tickets ficam; Conectar no cartão cria a sessão de novo. */
    public function deleteSession(ChannelLink $link): void
    {
        $this->reset('errorMessage', 'qr', 'qrValue', 'pairingCode', 'confirming');

        try {
            $link->deleteSession($this->channel);
        } catch (Throwable $exception) {
            $this->fail($exception);

            return;
        }

        $this->sessionMissing = true;
    }

    /** Remove a linha do canal, só se ele nunca atendeu ninguém (ticket e mensagem apontam para o canal). */
    public function deleteChannel(): void
    {
        if ($this->channel->tickets()->exists()) {
            $this->errorMessage = 'Este canal tem histórico de atendimento e não pode ser apagado.';
            $this->confirming = null;

            return;
        }

        // A sessão sai do WAHA antes da linha: uma sessão viva sem canal receberia mensagens que o app descarta.
        try {
            (new ChannelSession($this->channel))->deleteSession();
        } catch (Throwable $exception) {
            $this->confirming = null;
            $this->fail($exception);

            return;
        }

        $this->channel->delete();
        Auditor::record(AuditAction::ChannelDeleted, auth()->user(), $this->channel->name);
        $this->dispatch('channel-deleted');
    }

    public function refreshStatus(ChannelLink $link): void
    {
        try {
            $result = $link->refresh($this->channel);
        } catch (Throwable $exception) {
            $this->fail($exception);

            return;
        }

        $this->sessionMissing = $result['missing'];

        // Sessão que sumiu não traz estado: nada a fazer além de avisar.
        $status = $result['status'];

        if ($status?->needsQr() && $this->channel->active) {
            $this->refreshQr($link);
        } elseif ($status !== null) {
            $this->reset('qr', 'qrValue');
        }
    }

    public function requestPairingCode(ChannelLink $link): void
    {
        $this->reset('errorMessage', 'pairingCode');

        if (! $this->channel->active) {
            return;
        }

        $phone = $this->validPhone('pairingPhone', $this->pairingPhone);

        if ($phone === null) {
            return;
        }

        try {
            $this->pairingCode = $link->requestPairingCode($this->channel, $phone);
            $this->refreshQr($link);
        } catch (Throwable $exception) {
            $this->fail($exception);
        }
    }

    /**
     * O estado do canal mudou (evento do Reverb): a tela relê o banco na hora, sem esperar o próximo polling (que pergunta ao
     * WAHA e falha enquanto ele reinicia). Evento de outro canal não repinta este cartão.
     *
     * @param  array<string, mixed>  $payload
     */
    #[On('echo-private:inbox,.channel.status')]
    public function onChannelStatus(array $payload = []): void
    {
        if (($payload['channel_id'] ?? null) !== $this->channel->id) {
            $this->skipRender();
        }
    }

    public function sendTest(): void
    {
        $this->reset('errorMessage', 'sentMessage');

        $this->validate([
            'testPhone' => ['required', 'string'],
            'testText' => ['required', 'string', 'max:4096'],
        ]);

        $phone = $this->validPhone('testPhone', $this->testPhone);

        if ($phone === null) {
            return;
        }

        try {
            $id = (new ChannelSession($this->channel))->sendTestMessage($phone, $this->testText);
        } catch (Throwable $exception) {
            $this->fail($exception);

            return;
        }

        $this->sentMessage = 'Enviado: '.($id ?? 'sem id');
    }

    public function render(): View
    {
        $tickets = $this->channel->tickets();

        return view($this->compact ? 'livewire.setup.partials.channel-qr' : 'livewire.settings.channel-card', [
            'hasHistory' => $tickets->exists(),
            // A contagem só importa na janela de confirmação.
            'openTickets' => $this->confirming === null || $this->confirming === 'delete-channel'
                ? 0
                : $tickets->where('status', '<>', TicketStatus::ENCERRADO->value)->count(),
        ]);
    }

    private function refreshQr(ChannelLink $link): void
    {
        try {
            // O texto cru vai para o navegador desenhar com a logo; o PNG do WAHA só quando o texto não vem ou o desenho falhou.
            $qr = $link->qr($this->channel, $this->preferPng);
            $this->qrValue = $qr['value'];
            $this->qr = $qr['png'];
        } catch (Throwable $exception) {
            $this->reset('qr', 'qrValue');
            $this->fail($exception);
        }
    }

    /** O navegador não conseguiu desenhar o QR (biblioteca bloqueada, por exemplo): volta à imagem do WAHA. */
    public function qrFallback(ChannelLink $link): void
    {
        $this->preferPng = true;
        $this->refreshQr($link);
    }

    private function fail(Throwable $exception): void
    {
        // O poll roda a cada 5 s: sem o limite, o WAHA fora do ar gravaria um stack trace a cada 5 s.
        RateLimiter::attempt('channel-card-report:'.$this->channel->id.':'.$exception::class, self::REPORTS_PER_WINDOW, fn () => report($exception), 300);

        // Sem resposta HTTP (`null`), nenhuma das comparações abaixo vale.
        $status = $exception instanceof WahaRequestException ? $exception->statusCode : null;

        $this->errorMessage = match (true) {
            $exception instanceof ConnectionException => 'O WAHA não respondeu. Confira se ele está no ar e tente de novo.',
            in_array($status, [401, 403], true) => 'O WAHA recusou a chave de acesso (WAHA_API_KEY).',
            $status >= 500 => 'O WAHA respondeu com erro. Tente de novo em instantes.',
            default => 'Não foi possível falar com o WAHA. Tente de novo; se continuar, avise o administrador.',
        };
    }

    /** Só os dígitos do campo, se formam telefone com DDI e DDD; senão põe o erro no campo e devolve `null`. */
    private function validPhone(string $field, string $value): ?string
    {
        $phone = preg_replace('/\D/', '', $value) ?? '';

        if (! preg_match('/^\d{12,13}$/', $phone)) {
            $this->addError($field, 'Informe o telefone com DDI e DDD, só números.');

            return null;
        }

        return $phone;
    }
}
