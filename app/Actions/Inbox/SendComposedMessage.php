<?php

namespace App\Actions\Inbox;

use App\Jobs\SendTicketMessageJob;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\AgentRateLimits;
use App\Services\Inbox\AttachmentRules;
use App\Services\Inbox\OutgoingMessages;
use App\Services\Inbox\SendTicketMedia;
use App\Services\Inbox\Signature;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

use function array_key_first;
use function array_map;
use function count;
use function in_array;
use function is_array;
use function mb_strlen;

/**
 * Envia o que o atendente compôs: o texto e/ou os arquivos da bandeja. Cada arquivo é uma mensagem; o texto vira a legenda
 * do primeiro, exceto quando o primeiro é áudio (voz não tem legenda) ou a legenda passa de 1024 caracteres: nesses casos
 * sai antes, como mensagem própria. A ordem final é a da fila de saída.
 */
final class SendComposedMessage
{
    /** Tamanho máximo de uma mensagem de texto do WhatsApp na tela. */
    public const MESSAGE_LIMIT = 4096;

    private const SIGNED_LIMIT_ERROR = 'Com a assinatura, a mensagem passa de '.self::MESSAGE_LIMIT.' caracteres.';

    /**
     * O que recusaria este envio de forma previsível (texto acima do limite já com a assinatura, teto de envios), sem enviar nem gastar o
     * teto: quem vai assumir a conversa antes de enviar pergunta isto antes, para não ficar com ela sem mandar nada.
     *
     * @param  array<int, TemporaryUploadedFile>  $files
     */
    public function refusal(Ticket $ticket, User $by, string $draft, array $files): ?string
    {
        $captioned = $this->captionsFirstFile($draft, $files);
        $separateText = $draft !== '' && ! $captioned;

        // Sem texto, só arquivos que nenhum passa: quem só podia assumir não assume para não enviar nada.
        if ($draft === '' && $files !== []) {
            $errors = array_map(fn (TemporaryUploadedFile $file): ?string => AttachmentRules::validate($file), $files);

            if (! in_array(null, $errors, true)) {
                return $errors[array_key_first($errors)];
            }
        }

        if ($separateText && mb_strlen(Signature::apply($draft, $by, $ticket->sector)) > self::MESSAGE_LIMIT) {
            return self::SIGNED_LIMIT_ERROR;
        }

        return $this->limits->canSend($by, count($files) + ($separateText ? 1 : 0)) ? null : self::RATE_ERROR;
    }

    public const RATE_ERROR = 'Você está enviando mensagens rápido demais. Aguarde alguns segundos.';

    /** Legenda de mídia no WhatsApp: acima disto o texto sai como mensagem separada. */
    private const CAPTION_LIMIT = 1024;

    public function __construct(
        private readonly AgentRateLimits $limits,
        private readonly OutgoingMessages $outgoing,
        private readonly SendTicketMedia $media,
    ) {}

    /**
     * Só a primeira mensagem do envio cita: o texto separado ou, sem ele, o primeiro arquivo.
     *
     * @param  array<int, TemporaryUploadedFile>  $files
     * @return array{error: ?string, failures: list<string>} `error` = nada foi enviado (a bandeja fica); `failures` = arquivos recusados. Cada temporário é apagado logo após o próprio envio
     */
    public function __invoke(Ticket $ticket, User $by, string $draft, array $files, ?Message $quoted): array
    {
        $captioned = $this->captionsFirstFile($draft, $files);
        $separateText = $draft !== '' && ! $captioned;

        $text = $separateText ? Signature::apply($draft, $by, $ticket->sector) : '';

        if (mb_strlen($text) > self::MESSAGE_LIMIT) {
            return ['error' => self::SIGNED_LIMIT_ERROR, 'failures' => []];
        }

        // Freio contra conta comprometida ou laço no navegador: cada mensagem enviada conta, arquivo inclusive.
        if (! $this->limits->reserveSends($by, count($files) + ($separateText ? 1 : 0))) {
            return ['error' => self::RATE_ERROR, 'failures' => []];
        }

        if ($separateText) {
            SendTicketMessageJob::dispatch($this->outgoing->create($ticket, $by, $text, quoted: $quoted)->id);
            $quoted = null;
        }

        return ['error' => null, 'failures' => $this->sendFiles($ticket, $by, $files, $captioned ? $draft : '', $quoted)];
    }

    /**
     * @param  array<int, TemporaryUploadedFile>  $files
     */
    private function captionsFirstFile(string $draft, array $files): bool
    {
        if ($files === [] || $draft === '' || mb_strlen($draft) > self::CAPTION_LIMIT) {
            return false;
        }

        $info = AttachmentRules::inspect($files[0]);

        return is_array($info) && $info['kind'] !== 'audio';
    }

    /**
     * @param  array<int, TemporaryUploadedFile>  $files
     * @return list<string> mensagens de erro dos arquivos que o servidor recusou na hora de enviar
     */
    private function sendFiles(Ticket $ticket, User $by, array $files, string $caption, ?Message $quoted): array
    {
        $failures = [];

        foreach ($files as $position => $file) {
            try {
                ($this->media)($ticket, $by, $file, $position === 0 ? $caption : '', false, $position === 0 ? $quoted : null);
            } catch (InvalidArgumentException $e) {
                $failures[] = $e->getMessage();
            }

            $file->delete();
        }

        return $failures;
    }
}
