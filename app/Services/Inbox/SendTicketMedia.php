<?php

namespace App\Services\Inbox;

use App\Enums\MessageOrigin;
use App\Jobs\SendTicketMessageJob;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Media\MediaDisk;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

use function is_string;
use function str_starts_with;

/**
 * Envia um anexo do painel: confere o arquivo, guarda a cópia local (a espera pela reconexão e o reenvio precisam dela),
 * grava a linha e entrega à fila de saída. Cada arquivo é uma mensagem; a ordem entre eles é a da fila.
 */
class SendTicketMedia
{
    public function __construct(private readonly OutgoingMessages $messages) {}

    /**
     * @param  string  $caption  legenda (o texto digitado vai no primeiro arquivo)
     * @param  bool  $voice  gravação do microfone: vai como mensagem de voz
     * @param  Message|null  $quoted  a mensagem que este arquivo responde
     *
     * @throws InvalidArgumentException arquivo recusado pelas regras (quem chama valida antes e mostra o erro)
     */
    public function __invoke(Ticket $ticket, ?User $author, UploadedFile $file, string $caption = '', bool $voice = false, ?Message $quoted = null): Message
    {
        $info = AttachmentRules::inspect($file, $voice);

        if (is_string($info)) {
            throw new InvalidArgumentException($info);
        }

        $disk = MediaDisk::get();
        $path = $disk->putFileAs('outbound/'.now()->format('Y/m'), $file, Str::uuid()->toString().'.'.$info['ext']);

        if ($path === false) {
            throw new RuntimeException('Não foi possível guardar o arquivo no servidor.');
        }

        // A medida sai do arquivo: o WAHA (GOWS) não a manda no vídeo, nem no eco, e a bolha ficaria no formato padrão.
        [$width, $height] = match (true) {
            str_starts_with($info['mime'], 'image/') => ProtoMedia::imageFile($file->getPathname()),
            str_starts_with($info['mime'], 'video/') => ProtoMedia::videoFile($file->getPathname()),
            default => [null, null],
        };

        try {
            $message = $this->messages->record($ticket, $author, 'media', $caption, MessageOrigin::PAINEL, [
                'media_mime' => $info['mime'],
                'media_name' => $voice ? 'audio.'.$info['ext'] : $info['name'],
                'media_size' => $file->getSize(),
                'media_path' => $path,
                'media_width' => $width,
                'media_height' => $height,
                ...OutgoingMessages::quoteColumns($quoted),
            ]);
        } catch (Throwable $e) {
            // Sem linha não há dono para a cópia: ela não pode ficar órfã no disco.
            $disk->delete($path);

            throw $e;
        }

        SendTicketMessageJob::dispatch($message->id);

        return $message;
    }
}
