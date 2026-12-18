<?php

namespace App\Services\Bot;

use App\Models\Channel;
use App\Models\Sector;
use App\Models\Workflow;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

use function filter_var;
use function is_array;

/**
 * O que cada cartão da lista de automações mostra: estado, gatilho e resumo do rascunho. Vem das versões e dos canais já lidos,
 * sem consulta por cartão (só os setores, uma vez por lista).
 */
final class WorkflowCards
{
    /**
     * @param  Collection<int, Workflow>  $workflows  com `versions_count`
     * @param  Collection<int, Channel>  $channels
     * @return array{states: Collection<int, string>, triggers: Collection<int, non-falsy-string>, summaries: Collection<int, array{nodes: int, sectors: int}>}
     */
    public static function for(Collection $workflows, Collection $channels): array
    {
        $linked = $channels->whereNotNull('workflow_id')->groupBy('workflow_id');
        $menuIds = Sector::query()->visibleInMenu()->pluck('id');
        $existingIds = Sector::query()->pluck('id');

        return [
            'states' => $workflows->mapWithKeys(fn (Workflow $workflow): array => [$workflow->id => match (true) {
                $workflow->versions_count === 0 => 'Rascunho',
                $linked->has($workflow->id) => 'Ativo',
                default => 'Publicado',
            }]),
            'triggers' => $workflows->mapWithKeys(function (Workflow $workflow) use ($linked): array {
                $on = $linked->get($workflow->id);

                return [$workflow->id => $on === null
                    ? 'Sem canal: não atende nenhuma conversa nova'
                    : 'Toda conversa nova no WhatsApp '.Arr::join($on->pluck('name')->all(), ', ', ' e ')];
            }),
            'summaries' => $workflows->mapWithKeys(fn (Workflow $workflow): array => [$workflow->id => self::summary($workflow->draft, $menuIds, $existingIds)]),
        ];
    }

    /**
     * Resumo do rascunho para o cartão: quantos blocos e quantos setores ele cita (os fixos dos blocos Transferir; com
     * Menu de setores, a união deles com os setores que o menu mostra).
     *
     * @param  array<string, mixed>  $draft
     * @param  Collection<array-key, mixed>  $menuIds  ids dos setores visíveis no menu, consultados uma vez por lista
     * @param  Collection<array-key, mixed>  $existingIds  ids dos setores não apagados (qualquer status), consultados uma vez por lista
     * @return array{nodes: int, sectors: int}
     */
    private static function summary(array $draft, Collection $menuIds, Collection $existingIds): array
    {
        $raw = $draft['nodes'] ?? [];
        $nodes = collect(is_array($raw) ? $raw : []);
        // O JSON do rascunho traz o id como int ou texto de inteiro ("1e3" e "5.7" não valem); setor apagado não conta.
        $rawIds = $nodes->where('type', 'transferir')->pluck('data.setor_id');
        $validIds = $rawIds->map(fn ($id): int|false => filter_var($id, FILTER_VALIDATE_INT))->filter(fn ($id): bool => $id !== false);
        $fixed = $validIds->filter(fn (int $id): bool => $existingIds->contains($id));
        $ids = $nodes->contains('type', 'menu_setores') ? $fixed->merge($menuIds) : $fixed;

        return ['nodes' => $nodes->count(), 'sectors' => $ids->unique()->count()];
    }
}
