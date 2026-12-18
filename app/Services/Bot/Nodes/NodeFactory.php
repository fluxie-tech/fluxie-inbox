<?php

namespace App\Services\Bot\Nodes;

use App\Services\Bot\Flow\NodeType;

/**
 * O mapa do tipo do bloco para a classe dele.
 */
final class NodeFactory
{
    // Mapa e não `match`: o `match` exaustivo deixa um ramo de "nenhum caso" que nada alcança, e o PHPStan acusa chave faltando igual.
    private const NODES = [
        'inicio' => InicioNode::class,
        'mensagem' => MensagemNode::class,
        'menu_setores' => MenuSetoresNode::class,
        'menu' => MenuNode::class,
        'transferir' => TransferirNode::class,
        'encerrar' => EncerrarNode::class,
        'pergunta' => PerguntaNode::class,
        'condicao' => CondicaoNode::class,
        'esperar' => EsperarNode::class,
        'midia' => MidiaNode::class,
        'salvar_contato' => SalvarContatoNode::class,
        'etiquetar' => EtiquetarNode::class,
        'nota' => NotaNode::class,
    ];

    public static function make(NodeType $type): Node
    {
        return new (self::NODES[$type->value]);
    }
}
