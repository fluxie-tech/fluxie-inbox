<?php

namespace App\Services\Search;

use App\Models\Ticket;
use App\Models\User;
use App\Support\Navigation;
use App\Support\PhoneFormat;
use Illuminate\Support\Str;

use function array_filter;
use function array_values;
use function preg_match;
use function preg_match_all;
use function str_contains;
use function trim;

/** As ações do grupo "Ações" da paleta Ctrl+K: o que o usuário pode fazer agora, conferido pela política e pelo papel. */
final class PaletteActions
{
    /**
     * Na ordem: as do ticket aberto, Nova conversa, Trocar tema e Ir para. `$ticketId` vem do navegador: só vale se o usuário lê o ticket.
     *
     * @return list<array{label: string, url?: string, action?: string, phone?: string, ticket?: int}>
     */
    public function for(User $user, string $term, ?int $ticketId): array
    {
        $term = trim($term);
        $fold = fn (string $text): string => Str::lower(Str::ascii($text));

        $actions = [...$this->ticketActions($user, $ticketId)];

        if ($user->active) {
            $actions[] = $this->isPhone($term)
                ? ['label' => 'Nova conversa com '.PhoneFormat::display(PhoneFormat::toWaId($term)), 'action' => 'new', 'phone' => $term]
                : ['label' => 'Nova conversa', 'action' => 'new'];
        }

        $actions[] = ['label' => 'Trocar tema (claro/escuro)', 'action' => 'theme'];

        foreach (app(Navigation::class)->visible($user) as $item) {
            $prefix = $item->section === Navigation::SECTION_CONFIGURACAO ? 'Configuração › ' : '';
            $actions[] = ['label' => 'Ir para '.$prefix.$item->label, 'url' => route($item->route)];
        }

        // O telefone digitado não passa pelo filtro de texto: o rótulo dele é o número, não o que se busca.
        return array_values(array_filter($actions, fn (array $action): bool => isset($action['phone']) || $term === '' || str_contains($fold($action['label']), $fold($term))));
    }

    /** @return list<array{label: string, action: string, ticket: int}> */
    private function ticketActions(User $user, ?int $ticketId): array
    {
        $ticket = $ticketId === null ? null : Ticket::query()->readableBy($user)->find($ticketId);

        if ($ticket === null) {
            return [];
        }

        return array_values(array_filter([
            $user->can('claim', $ticket) ? ['label' => 'Assumir '.$ticket->protocol, 'action' => 'claim', 'ticket' => $ticket->id] : null,
            $user->can('close', $ticket) ? ['label' => 'Encerrar '.$ticket->protocol, 'action' => 'close', 'ticket' => $ticket->id] : null,
        ]));
    }

    /** Só dígitos, espaço e `()+-.`, com 10 dígitos ou mais, que viram um id de chat e não são um protocolo (`2026-000901`). */
    private function isPhone(string $term): bool
    {
        return preg_match('/^[\d\s()+.\-]+$/', $term) === 1
            && preg_match_all('/\d/', $term) >= 10
            && preg_match('/^\d{4}-\d+$/', $term) !== 1
            && PhoneFormat::toWaId($term) !== null;
    }
}
