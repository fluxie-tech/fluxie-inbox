<?php

namespace App\Livewire\Inbox\Concerns;

use App\Actions\Inbox\SendComposedMessage;
use App\Events\AgentTyping;
use App\Models\QuickReply;
use App\Models\Ticket;
use App\Services\Inbox\AgentRateLimits;
use App\Services\Inbox\AttachmentRules;
use App\Services\Inbox\ConcurrentReply;
use App\Services\Inbox\PanelPresence;
use App\Services\Inbox\QuickReplyLookup;
use App\Services\Inbox\ReplyClaim;
use App\Services\Inbox\SendOnce;
use App\Services\Inbox\SendTicketMedia;
use Illuminate\Support\MessageBag;
use InvalidArgumentException;
use Livewire\Attributes\Renderless;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

use function array_is_list;
use function array_values;
use function assert;
use function count;
use function trim;

/**
 * A barra de envio do inbox: texto, bandeja de arquivos e gravador de voz. O componente que usa precisa oferecer
 * `selected()` (o ticket na tela, já filtrado pela visibilidade), `user()` e `lookup()`.
 */
trait ComposesMessages
{
    use WithFileUploads;

    public string $draft = '';

    /** O arquivo que acabou de subir; `commitUpload` o move para a bandeja ou o descarta. */
    public ?TemporaryUploadedFile $upload = null;

    /** A gravação de voz que o navegador acabou de subir; `sendVoice` a envia. */
    public ?TemporaryUploadedFile $voice = null;

    /** Alguém respondeu enquanto o atendente escrevia: a pergunta do diálogo "Enviar mesmo assim?"; nada foi enviado. */
    public ?string $confirmSendQuestion = null;

    /** @var array<int, TemporaryUploadedFile> Bandeja: arquivos aceitos, na ordem de envio. */
    public array $attachments = [];

    /**
     * Dos ids com rascunho guardado no navegador, os de ticket encerrado que o usuário ainda vê (o navegador apaga esses
     * rascunhos). Só inteiros positivos, até 200: o id vem do navegador.
     *
     * @param  array<mixed>  $ids
     * @return list<int>
     */
    #[Renderless]
    public function closedDraftTickets(array $ids): array
    {
        return $this->lookup()->closedAmong($this->user(), $ids);
    }

    /**
     * Todas as respostas que o usuário pode usar, uma vez por compositor: o botão e o `/` filtram no navegador (resources/js/quick-reply-search.js).
     *
     * @return list<array{id: int, shortcut: string, body: string}>
     */
    #[Renderless]
    public function quickReplyList(): array
    {
        $this->authorizeCompose($this->selected());

        $list = app(QuickReplyLookup::class)->all($this->user())
            ->map(fn (QuickReply $reply): array => ['id' => $reply->id, 'shortcut' => $reply->shortcut, 'body' => $reply->body])->all();
        // `get()` devolve as chaves 0, 1, 2…: sem `array_values`, o JSON segue sendo uma lista.
        assert(array_is_list($list));

        return $list;
    }

    /** Entra na bandeja o arquivo que acabou de subir (um por requisição); o servidor decide se ele fica. */
    public function commitUpload(int $ticketId): void
    {
        $ticket = $this->selected();
        $this->authorizeCompose($ticket);
        $this->resetErrorBag('attachments');

        $file = $this->upload;
        $this->upload = null;

        if ($file === null) {
            return;
        }

        // O arquivo subiu enquanto o atendente estava em outra conversa: não entra na bandeja desta.
        if ($ticketId !== $ticket->id) {
            $file->delete();

            return;
        }

        $error = count($this->attachments) >= AttachmentRules::MAX_FILES
            ? 'No máximo '.AttachmentRules::MAX_FILES.' arquivos por envio.'
            : AttachmentRules::validate($file);

        if ($error !== null) {
            $this->addError('attachments', $error);
            $file->delete();

            return;
        }

        $this->attachments[] = $file;
    }

    public function removeAttachment(int $index): void
    {
        $file = $this->attachments[$index] ?? null;

        if ($file !== null) {
            $file->delete();
            unset($this->attachments[$index]);
            $this->attachments = array_values($this->attachments);
        }
    }

    /**
     * Envia o texto e/ou os arquivos da bandeja. Cada arquivo é uma mensagem; o texto vira a legenda do primeiro, exceto
     * quando o primeiro é áudio (voz não tem legenda) ou a legenda passa de 1024 caracteres: nesses casos sai antes, como
     * mensagem própria. A ordem final é a da fila de saída.
     *
     * `$anchorId` é o maior id de mensagem que a tela mostrava quando o atendente começou a escrever: se um colega ou o celular
     * respondeu depois dele, nada sai e `confirmSendQuestion` traz a pergunta (o diálogo chama de novo com `$confirmed`).
     */
    public function send(?int $anchorId = null, bool $confirmed = false, ?string $sendKey = null): void
    {
        $ticket = $this->readableTicket();

        if ($ticket === null) {
            return;
        }

        $claims = $this->authorizeCompose($ticket);
        $this->confirmSendQuestion = null;

        $this->draft = trim($this->draft);

        // `/ok` + Enter vira o texto cadastrado, no campo e editável; o envio é o próximo Enter.
        $expanded = app(QuickReplyLookup::class)->expandShortcut($this->user(), $this->draft);

        if ($expanded !== null) {
            $this->draft = $expanded;

            return;
        }

        $this->validateDraft();

        if ($this->mustConfirmSend($ticket, $anchorId, $confirmed)) {
            return;
        }

        // O que recusa de forma previsível vem antes do assumir: assumir sem enviar nada é o que esta ordem evita.
        $refusal = $claims ? app(SendComposedMessage::class)->refusal($ticket, $this->user(), $this->draft, $this->attachments) : null;

        if ($refusal !== null) {
            $this->addError('draft', $refusal);

            return;
        }

        if (! $this->claimedToSend($ticket, $claims)) {
            return;
        }

        // A resposta do envio pode chegar cortada depois de ele ter saído: o mesmo código de novo é repetição, não vale enviar outra vez.
        if (! app(SendOnce::class)->first($this->user(), $sendKey)) {
            $this->repeatedSend($sendKey);

            return;
        }

        $this->finishSend($this->compose($ticket, $sendKey), $sendKey);
    }

    /**
     * @return array{error: ?string, failures: list<string>}
     */
    private function compose(Ticket $ticket, ?string $sendKey): array
    {
        try {
            return app(SendComposedMessage::class)($ticket, $this->user(), $this->draft, $this->attachments, $this->quotedMessage($ticket->id));
        } catch (Throwable $e) {
            // Nada saiu: sem liberar, o reenvio cairia em "já tinha saído" e a pessoa perderia o texto.
            app(SendOnce::class)->release($this->user(), $sendKey);

            throw $e;
        }
    }

    /** Código já anotado: se o envio terminou, é repetição (limpa o campo); se ainda não, o campo fica e o atendente tenta de novo. */
    private function repeatedSend(?string $sendKey): void
    {
        if (! app(SendOnce::class)->wasSent($this->user(), $sendKey)) {
            $this->notice = 'O envio anterior ainda não terminou. Tente de novo em instantes.';

            return;
        }

        $this->discardAttachments();
        $this->reset('draft');
        $this->cancelReply();
        $this->notice = 'Essa mensagem já tinha saído.';
        $this->dispatch('transcript-refresh');
    }

    /** @param  array{error: ?string, failures: list<string>}  $result */
    private function finishSend(array $result, ?string $sendKey): void
    {
        if ($result['error'] !== null) {
            app(SendOnce::class)->release($this->user(), $sendKey);
            $this->addError('draft', $result['error']);

            return;
        }

        app(SendOnce::class)->confirm($this->user(), $sendKey);
        $this->reset('draft', 'attachments');
        $this->cancelReply();

        foreach ($result['failures'] as $failure) {
            $this->addError('attachments', $failure);
        }

        // O transcript é um componente à parte: só ele sabe que há mensagem nova na linha.
        $this->dispatch('transcript-refresh');
    }

    /**
     * O atendente começou ou parou de gravar áudio: o cliente vê "gravando áudio…". Chega a cada poucos segundos
     * enquanto grava, então tem limite próprio (separado do de envio) e nunca devolve erro ao navegador.
     */
    #[Renderless]
    public function recording(bool $on, int $ticketId): void
    {
        $this->announcePresence($on, $ticketId, recording: true);
    }

    /**
     * O atendente digita no campo: o cliente vê "digitando…". O navegador limita o início (um aviso a cada poucos segundos) e
     * avisa a pausa; aqui só se protege com o teto de chamadas. Não repinta a tela.
     */
    #[Renderless]
    public function typing(bool $on, int $ticketId): void
    {
        $this->announcePresence($on, $ticketId, recording: false);
    }

    private function announcePresence(bool $on, int $ticketId, bool $recording): void
    {
        // O ticket vem do gravador (o da conversa em que ele nasceu), não da seleção atual: ao trocar de conversa, o aviso de
        // "parou" ainda precisa chegar ao cliente certo.
        $ticket = $this->lookup()->visibleOrFail($this->user(), $ticketId);

        if (! $this->user()->can('reply', $ticket)) {
            // Só quem pode responder gera "digitando"; quem só pode assumir (o campo está na tela) volta em silêncio e os demais levam 403.
            if ($on) {
                app(ReplyClaim::class)->needed($this->user(), $ticket);
            }

            return;
        }

        $limits = app(AgentRateLimits::class);

        if (! ($on ? $limits->allowPresence($this->user()) : $limits->allowPresenceOff($this->user()))) {
            return;
        }

        // O "digitando" do painel não espera o WAHA: se o aviso ao cliente falhar, o colega ainda vê.
        AgentTyping::dispatch($ticket->id, $this->user()->id, $on, $recording);
        app(PanelPresence::class)->announce($ticket, $on, $recording);
    }

    /** Uma gravação nova que chega apaga o temporário da anterior que esperava o diálogo (o "Cancelar" mantém a prévia e o "Enviar" sobe outra cópia). */
    public function updatingVoice(): void
    {
        $this->voice?->delete();
    }

    /**
     * Envia a gravação que o navegador acabou de subir (`voice`) como mensagem de voz do WhatsApp. Verdadeiro = nada mais a fazer
     * (saiu, ou não há o que enviar); falso = a gravação ficou à espera (pergunta, assumir perdido ou erro em `voice`) e a prévia deve ficar.
     */
    public function sendVoice(int $ticketId, ?int $anchorId = null, bool $confirmed = false, ?string $sendKey = null): bool
    {
        $ticket = $this->readableTicket();

        if ($ticket === null) {
            // A gravação não pode mais ir a este ticket: descarta o temporário (o texto do rascunho fica).
            $this->voice?->delete();
            $this->voice = null;

            return true;
        }

        $claims = $this->authorizeCompose($ticket);
        $this->confirmSendQuestion = null;
        $this->resetErrorBag('voice');

        $file = $this->voice;

        if ($file === null) {
            return true;
        }

        // A gravação nasceu em outra conversa (o atendente trocou de ticket no meio): nunca vai para a que está na tela.
        if ($ticketId !== $ticket->id) {
            $this->voice = null;
            $file->delete();

            return true;
        }

        // A gravação já subida fica à espera da resposta do diálogo: o "Enviar" reenvia a mesma.
        if ($this->mustConfirmSend($ticket, $anchorId, $confirmed)) {
            return false;
        }

        // O "Tente de novo" depois de uma resposta cortada sobe outra cópia da mesma gravação: o mesmo código é repetição, não vale enviar outra vez.
        // A chave vem antes do assumir, para a repetição não assumir de novo nem gastar o teto de envios.
        if (! app(SendOnce::class)->first($this->user(), $sendKey)) {
            return $this->repeatedVoice($file, $sendKey);
        }

        if (! $this->claimedAndStoredVoice($ticket, $file, $claims, $sendKey)) {
            return false;
        }

        $file->delete();
        $this->dispatch('transcript-refresh');

        return true;
    }

    /** Assume e grava a gravação com a chave consumida: libera a chave se nada saiu (ou se lançou), confirma se saiu. Falso = a gravação fica à espera. */
    private function claimedAndStoredVoice(Ticket $ticket, TemporaryUploadedFile $file, bool $claims, ?string $sendKey): bool
    {
        try {
            $claimed = $this->claimedVoice($ticket, $file, $claims);
        } catch (Throwable $e) {
            app(SendOnce::class)->release($this->user(), $sendKey);

            throw $e;
        }

        /** @var MessageBag $errors */
        $errors = $this->getErrorBag();

        if (! $claimed || $errors->has('voice')) {
            app(SendOnce::class)->release($this->user(), $sendKey);

            return false;
        }

        app(SendOnce::class)->confirm($this->user(), $sendKey);

        return true;
    }

    /** Código já anotado: se o envio terminou, a gravação some (nada a fazer); se não, ela fica e o atendente tenta de novo. */
    private function repeatedVoice(TemporaryUploadedFile $file, ?string $sendKey): bool
    {
        if (! app(SendOnce::class)->wasSent($this->user(), $sendKey)) {
            $this->addError('voice', 'O envio anterior ainda não terminou. Tente de novo em instantes.');

            return false;
        }

        $file->delete();
        $this->voice = null;
        $this->notice = 'Essa mensagem já tinha saído.';
        $this->dispatch('transcript-refresh');

        return true;
    }

    /**
     * Confere a gravação, assume (se for o caso) e grava. Arquivo e teto de envios são conferidos antes do assumir (que não se desfaz);
     * a reserva do teto fica logo depois dele. Falso = perdeu a corrida do assumir: a gravação continua à espera, nada foi enviado.
     */
    private function claimedVoice(Ticket $ticket, TemporaryUploadedFile $file, bool $claims): bool
    {
        // shortcut: entre o canSend (peek) e o reserveSends a mesma pessoa em outra aba pode chegar ao teto e deixar a conversa assumida sem envio; raro, a gravação fica à espera.
        $error = AttachmentRules::validate($file, true);

        if ($claims && $error === null && ! app(AgentRateLimits::class)->canSend($this->user(), 1)) {
            $error = SendComposedMessage::RATE_ERROR;
        }

        if ($error === null && ! $this->claimedToSend($ticket, $claims)) {
            return false;
        }

        $this->voice = null;

        if ($error === null && ! $this->reserveSends(1)) {
            $error = SendComposedMessage::RATE_ERROR;
        }

        $error ??= $this->storeVoice($ticket, $file);

        if ($error !== null) {
            $this->addError('voice', $error);
        }

        return true;
    }

    /** "Cancelar" do diálogo: fecha a pergunta; o texto (ou a gravação) continua onde estava. */
    #[Renderless]
    public function dismissSendQuestion(): void
    {
        $this->confirmSendQuestion = null;
    }

    /** O ticket aberto, se o usuário ainda o vê; se saiu do que ele vê no meio do caminho, aviso na tela e nada sai (sem 404). */
    private function readableTicket(): ?Ticket
    {
        $ticket = $this->ticketId === null ? null : $this->lookup()->readable($this->user(), $this->ticketId);

        if ($ticket === null) {
            if ($this->ticketId !== null) {
                Ticket::findOrFail($this->ticketId);
            }
            $this->notice = 'Esta conversa não está mais disponível para você.';
        }

        return $ticket;
    }

    /** O campo vale para quem responde e para quem pode assumir para responder; devolve se o envio precisa assumir antes (403 nos demais). */
    private function authorizeCompose(Ticket $ticket): bool
    {
        return app(ReplyClaim::class)->needed($this->user(), $ticket);
    }

    /** Assume antes de enviar, quando o envio é de quem só podia assumir; falso = outra pessoa foi mais rápida (aviso na tela, nada enviado). */
    private function claimedToSend(Ticket $ticket, bool $claims): bool
    {
        if (! $claims) {
            return true;
        }

        $lost = app(ReplyClaim::class)->claim($this->user(), $ticket);

        if ($lost !== null) {
            $this->notice = $lost;

            return false;
        }

        // O card muda para "Em atendimento", às vezes muito abaixo: a lista rola até ele (o mesmo aviso do Assumir).
        $this->dispatch('queue-reveal', id: $ticket->id);

        return true;
    }

    /** A checagem de resposta concorrente, depois da autorização e antes de gravar ou enfileirar; verdadeiro = pergunta feita, não envie. */
    private function mustConfirmSend(Ticket $ticket, ?int $anchorId, bool $confirmed): bool
    {
        $this->confirmSendQuestion = $confirmed ? null : app(ConcurrentReply::class)->question($ticket, $this->user(), $anchorId);

        return $this->confirmSendQuestion !== null;
    }

    private function storeVoice(Ticket $ticket, TemporaryUploadedFile $file): ?string
    {
        try {
            app(SendTicketMedia::class)($ticket, $this->user(), $file, '', true);
        } catch (InvalidArgumentException $e) {
            return $e->getMessage();
        }

        return null;
    }

    private function validateDraft(): void
    {
        // Sem arquivo o texto é obrigatório; com arquivo ele é só a legenda.
        $this->validate(
            ['draft' => [$this->attachments === [] ? 'required' : 'nullable', 'string', 'max:'.SendComposedMessage::MESSAGE_LIMIT]],
            ['draft.required' => 'Escreva uma mensagem.', 'draft.max' => 'A mensagem passa de '.SendComposedMessage::MESSAGE_LIMIT.' caracteres.'],
        );
    }

    private function discardAttachments(): void
    {
        foreach ($this->attachments as $file) {
            $file->delete();
        }

        $this->reset('attachments', 'upload');
    }

    private function reserveSends(int $count): bool
    {
        return app(AgentRateLimits::class)->reserveSends($this->user(), $count);
    }
}
