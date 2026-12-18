<?php

namespace App\Services\Bot\Flow;

use function array_map;
use function count;
use function in_array;
use function max;
use function range;
use function str_contains;
use function str_starts_with;

/** Os blocos do workflow. O valor é o `type` gravado no grafo. */
enum NodeType: string
{
    /** O texto do bloco Nota para a equipe passa de quantos caracteres é recusado ao publicar. */
    public const NOTE_MAX_LENGTH = 1000;

    /** Arquivo do bloco Enviar mídia: só da pasta `bot/` do disco local, sem subir de diretório (o resto do storage nunca vai ao cliente). */
    public static function isBotMediaPath(string $path): bool
    {
        return str_starts_with($path, 'bot/') && ! str_contains($path, '..');
    }

    case Inicio = 'inicio';
    case Mensagem = 'mensagem';
    case MenuSetores = 'menu_setores';
    case Menu = 'menu';
    case Pergunta = 'pergunta';
    case Condicao = 'condicao';
    case Esperar = 'esperar';
    case Midia = 'midia';
    case SalvarContato = 'salvar_contato';
    case Etiquetar = 'etiquetar';
    case Nota = 'nota';
    case Transferir = 'transferir';
    case Encerrar = 'encerrar';

    /** O bloco para e espera a resposta do cliente. */
    public function waits(): bool
    {
        return in_array($this, [self::MenuSetores, self::Menu, self::Pergunta], true);
    }

    /** O fluxo termina aqui. */
    public function isFinal(): bool
    {
        return $this === self::Transferir || $this === self::Encerrar;
    }

    /**
     * As portas de saída que precisam estar ligadas. `erro` é sempre opcional (sem ligação, o cliente vai à fila padrão).
     *
     * @return list<string>
     */
    public function ports(NodeData $data): array
    {
        return match ($this) {
            self::Transferir, self::Encerrar => [],
            self::MenuSetores => ['setor'],
            self::Condicao => ['true', 'false'],
            self::Menu => array_map(fn (int $i): string => 'opt:'.$i, range(1, max(1, count($data->list('opcoes'))))),
            default => ['out'],
        };
    }
}
