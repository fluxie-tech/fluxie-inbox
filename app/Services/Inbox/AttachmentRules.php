<?php

namespace App\Services\Inbox;

use finfo;
use Illuminate\Http\UploadedFile;

use function basename;
use function file_get_contents;
use function in_array;
use function is_file;
use function is_string;
use function mb_substr;
use function pathinfo;
use function preg_replace;
use function str_replace;
use function str_starts_with;
use function strtolower;
use function substr;
use function trim;

/**
 * O que um atendente pode anexar. O tipo vem do CONTEÚDO do arquivo (libmagic), nunca da extensão nem do tipo que o
 * navegador declarou, e a extensão ainda precisa combinar com o conteúdo: um executável renomeado para `.pdf` e um PDF
 * chamado `.exe` são recusados.
 */
final class AttachmentRules
{
    public const MAX_BYTES = 16 * 1024 * 1024;

    public const MAX_FILES = 10;

    /** Bytes lidos do começo da gravação para conferir o cabeçalho Ogg/Opus (`OggOpus::isMono` olha até o byte 38). */
    private const VOICE_HEADER_BYTES = 38;

    /** Algumas versões do libmagic chamam o OGG de `application/ogg`; vale como `audio/ogg`. */
    private const MIME_ALIASES = ['application/ogg' => 'audio/ogg'];

    /**
     * Tipo detectado no conteúdo => extensões aceitas. O libmagic ora chama o `.docx` de zip, o `.doc` de CDFV2 e o
     * `.csv` de texto puro; as extensões amarram cada caso (texto puro só vale como `.csv`).
     *
     * @var array<string, list<string>>
     */
    private const TYPES = [
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/webp' => ['webp'],
        'application/pdf' => ['pdf'],
        'application/msword' => ['doc'],
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['docx'],
        'application/vnd.ms-excel' => ['xls'],
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ['xlsx'],
        'application/x-ole-storage' => ['doc', 'xls'],
        'application/cdfv2' => ['doc', 'xls'],
        'application/zip' => ['docx', 'xlsx'],
        'text/plain' => ['csv'],
        'text/csv' => ['csv'],
        'application/csv' => ['csv'],
        'audio/mpeg' => ['mp3'],
        'audio/ogg' => ['ogg', 'oga', 'opus'],
        'audio/mp4' => ['m4a'],
        'audio/x-m4a' => ['m4a'],
        'video/mp4' => ['mp4', 'm4a'],
    ];

    /**
     * Gravação do microfone: só OGG/Opus mono, que o navegador monta sem recodificar (resources/js/voice-config.js) e o
     * WAHA envia sem converter. Qualquer outra coisa é recusada: o caminho antigo, convertido pelo WAHA, perdia a onda.
     *
     * @var array<string, list<string>>
     */
    private const VOICE_TYPES = [
        'audio/ogg' => ['ogg'],
    ];

    /** Mensagem de erro em pt-BR, ou `null` quando o arquivo pode ser enviado. */
    public static function validate(UploadedFile $file, bool $voice = false): ?string
    {
        $info = self::inspect($file, $voice);

        return is_string($info) ? $info : null;
    }

    /**
     * @return array{mime: string, ext: string, kind: string, name: string}|string o que o arquivo é, ou a mensagem de erro
     */
    public static function inspect(UploadedFile $file, bool $voice = false): array|string
    {
        $name = self::safeName($file->getClientOriginalName());

        // O temporário do Livewire sai do disco (limpeza de 24 h): getRealPath() devolve o caminho mesmo sem o arquivo.
        $path = "{$file->getRealPath()}";

        if (! $file->isValid() || ! is_file($path)) {
            return "Não foi possível receber o arquivo {$name}.";
        }

        $size = $file->getSize();

        if ($size === 0) {
            return "O arquivo {$name} está vazio.";
        }

        if ($size > self::MAX_BYTES) {
            return "O arquivo {$name} passa de 16 MB.";
        }

        // Com FILEINFO_MIME_TYPE o libmagic devolve só o tipo, sem parâmetros (o `CDFV2` vem em maiúsculas).
        $detected = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        $mime = strtolower("{$detected}");
        $mime = self::MIME_ALIASES[$mime] ?? $mime;
        $ext = strtolower(pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION));

        if (! self::accepts($path, $mime, $ext, $voice)) {
            return $voice
                ? "A gravação {$name} não é OGG/Opus mono. Grave de novo no Chrome, Edge ou Firefox."
                : "O arquivo {$name} não é de um tipo aceito (fotos, PDF, Word, Excel, áudio e vídeo MP4).";
        }

        $kind = self::kind($mime, $ext);

        return ['mime' => self::normalizedMime($mime, $kind, $ext), 'ext' => $ext, 'kind' => $kind, 'name' => $name];
    }

    /** Tipo e extensão combinam; na gravação do microfone o cabeçalho ainda precisa ser Opus mono. */
    private static function accepts(string $path, string $mime, string $ext, bool $voice): bool
    {
        $accepted = ($voice ? self::VOICE_TYPES : self::TYPES)[$mime] ?? null;

        if ($accepted === null || ! in_array($ext, $accepted, true)) {
            return false;
        }

        $header = file_get_contents($path, length: self::VOICE_HEADER_BYTES);

        return ! $voice || OggOpus::isMono("{$header}");
    }

    /** `image`, `video`, `audio` ou `document`, pelo endpoint que o WAHA exige para cada um. */
    private static function kind(string $mime, string $ext): string
    {
        return match (true) {
            str_starts_with($mime, 'image/') => 'image',
            str_starts_with($mime, 'audio/'), $ext === 'm4a' => 'audio',
            $mime === 'video/mp4' => 'video',
            default => 'document',
        };
    }

    /** O mesmo critério de `kind`, a partir do tipo já gravado na mensagem. */
    public static function kindOfStored(string $mime): string
    {
        return match (true) {
            str_starts_with($mime, 'image/') => 'image',
            str_starts_with($mime, 'audio/') => 'audio',
            str_starts_with($mime, 'video/') => 'video',
            default => 'document',
        };
    }

    /** Nome sem caminho nem caractere de controle, no máximo 100 caracteres. */
    public static function safeName(string $name): string
    {
        $base = basename(str_replace('\\', '/', $name));
        $base = preg_replace('/[\x00-\x1f\x7f]+/u', '', $base) ?? '';
        $base = trim($base);

        if ($base === '' || $base === '.' || $base === '..') {
            return 'arquivo';
        }

        return mb_substr($base, 0, 100);
    }

    private static function normalizedMime(string $mime, string $kind, string $ext): string
    {
        return match (true) {
            $kind === 'audio' && str_starts_with($mime, 'video/') => 'audio/'.substr($mime, 6),
            $mime === 'application/zip' => $ext === 'docx'
                ? 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
                : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            in_array($mime, ['application/x-ole-storage', 'application/cdfv2'], true) => $ext === 'doc' ? 'application/msword' : 'application/vnd.ms-excel',
            in_array($mime, ['text/plain', 'application/csv'], true) => 'text/csv',
            default => $mime,
        };
    }
}
