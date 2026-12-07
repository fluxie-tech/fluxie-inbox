<?php

namespace App\Services\Inbox;

use App\Enums\ClosedReason;
use App\Enums\QueueSort;
use App\Enums\TagScope;
use App\Enums\TicketStatus;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Support\TicketQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tudo o que a Fila lê do banco para se desenhar: a lista aberta, as abas, os encerrados recentes, a presença do cliente e as etiquetas.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") a Fila junta tickets, mensagens, etiquetas, canais e as ordens num só retrato
 */
final class TicketQueueQuery
{
    /** Prévia da lista: o texto ou, quando não há, o nome do tipo de conteúdo. */
    private const PREVIEW_SQL = "case when revoked_at is not null then 'Apagada · ' else '' end || "
        ."case when type = 'location' then 'Localização' when type = 'contact' then 'Contato' "
        ."when body <> '' then left(body, 200) when type = 'view_once' then 'Visualização única' "
        ."when media_mime = 'image/webp' then 'Figurinha' when media_mime like 'image/%' then 'Foto' "
        ."when media_mime like 'audio/%' then 'Áudio' when media_mime like 'video/%' then 'Vídeo' "
        ."when type = 'media' then 'Arquivo' else '['||type||']' end";

    /** A aba "Encerrados" mostra só o recente; a busca completa fica no Histórico. */
    private const CLOSED_TAB_DAYS = 7;

    private const CLOSED_TAB_LIMIT = 50;

    /**
     * O que o componente da Fila desenha: a lista aberta (lida uma vez e reaproveitada pela presença e pelo setor), as abas, os
     * encerrados recentes e as etiquetas (`$withPresence` falso: sem ler a presença do cliente). O que é só da conversa aberta (cabeçalho, resumo) fica com o `Inbox`.
     *
     * @return array{contactTags: Collection<int, Tag>, ticketTags: Collection<int, Tag>, pending: EloquentCollection<int, Ticket>, waiting: EloquentCollection<int, Ticket>, active: EloquentCollection<int, Ticket>, closed: EloquentCollection<int, Ticket>, clientPresence: array<int, string>, tabCounts: array{pendentes: int, aguardando: int, meus: int}, showSector: bool, showChannel: bool}
     */
    public function queue(User $user, string $tab, ?int $tagId, string $search, QueueSort $sort, bool $withPresence = true): array
    {
        $list = $this->open($user, $tab, $tagId, $search, $sort);
        $tags = Tag::query()->get();

        return [
            'contactTags' => Tag::sortedByName($tags->where('scope', TagScope::CONTATO)),
            'ticketTags' => Tag::sortedByName($tags->where('scope', TagScope::CONVERSA)),
            'pending' => $list->where('status', TicketStatus::PENDENTE),
            'waiting' => $list->where('status', TicketStatus::AGUARDANDO),
            'active' => $list->where('status', TicketStatus::EM_ATENDIMENTO),
            'closed' => $this->recentlyClosed($user, $tab, $search),
            // "Digitando…" do cliente guardado no Redis: quem abre a tela no meio da digitação já o vê (os avisos seguintes vêm pelo Reverb).
            // Só na carga da página: o `queuePresence.init()` lê o atributo uma vez, então num redesenho do Livewire ele vai vazio.
            'clientPresence' => $withPresence ? app(ClientPresence::class)->states(array_values(array_map(intval(...), $list->modelKeys()))) : [],
            'tabCounts' => $this->counts($user),
            'showSector' => QueueOverview::showSector($list),
            // O selo do número só ajuda quando há mais de um número ativo.
            'showChannel' => Channel::showsNumberInHeader(),
        ];
    }

    /**
     * O que a conversa aberta usa da Fila: o resumo do dia (só sem ticket aberto, aí as contagens são lidas), o "digitando…" do cliente
     * guardado no Redis para o ticket aberto (a Fila semeia os da lista) e o selo do número, que só ajuda com mais de um número ativo.
     *
     * @return array{summary: array{waiting: int, mine: int, nearest: ?Ticket}|null, clientPresence: array<int, string>, showChannel: bool}
     */
    public function conversation(User $user, ?Ticket $ticket): array
    {
        return [
            'summary' => $ticket === null ? QueueOverview::summary(null, $user, $this->counts($user)) : null,
            'clientPresence' => $ticket === null ? [] : app(ClientPresence::class)->states([$ticket->id]),
            'showChannel' => Channel::showsNumberInHeader(),
        ];
    }

    /** @return EloquentCollection<int, Ticket> */
    private function open(User $user, string $tab, ?int $tagId, string $search, QueueSort $sort): EloquentCollection
    {
        return Ticket::query()
            ->open()
            ->visibleTo($user)
            ->with(['contact.tags', 'channel', 'tags', 'assignee', 'sector'])
            ->tap(TicketQueue::withUnread(...))
            ->addSelect(['preview' => Message::query()
                ->selectRaw(self::PREVIEW_SQL)->whereColumn('ticket_id', 'tickets.id')->orderByDesc('sent_at')->orderByDesc('id')->limit(1)])
            ->when($tab === 'pendentes', fn (Builder $q) => $q->where('status', TicketStatus::PENDENTE->value))
            ->when($tab === 'aguardando', fn (Builder $q) => $q->where('status', TicketStatus::AGUARDANDO->value))
            ->when($tab === 'meus', fn (Builder $q) => $q->where('assigned_user_id', $user->id))
            ->when($tagId !== null, fn (Builder $q) => TicketQueue::withTag($q, (int) $tagId))
            ->tap(fn (Builder $q) => TicketTextSearch::apply($q, $search))
            // Mais urgente: quem espera resposta vem antes (o mais antigo primeiro); quem já foi respondido segue pela última mensagem do cliente.
            // Mais recente: só a última mensagem do cliente.
            ->when($sort === QueueSort::URGENTE,
                fn (Builder $q) => $q->orderByRaw('waiting_since is null')->orderBy('waiting_since')->orderByRaw('coalesce(last_inbound_at, opened_at) desc')->orderBy('id'),
                fn (Builder $q) => $q->orderByRaw('coalesce(last_inbound_at, opened_at) desc')->orderByDesc('id'))
            ->get();
    }

    /**
     * As três contagens das abas numa consulta só. `visible` marca, por ticket aberto, se `visibleTo` o deixa ver; o `meus` conta por
     * `assigned_user_id` mesmo fora do que o usuário vê (inativo, por exemplo).
     *
     * @return array{pendentes: int, aguardando: int, meus: int}
     */
    public function counts(User $user): array
    {
        $open = Ticket::query()->open()->select('status', 'assigned_user_id')->addSelect(['visible' => Ticket::query()
            ->from('tickets', 'seen')->visibleTo($user)->selectRaw('true')->whereColumn('seen.id', 'tickets.id')]);

        $row = (array) DB::query()->fromSub($open, 'open')->selectRaw(
            'count(*) filter (where status = ? and visible) as pendentes, count(*) filter (where status = ? and visible) as aguardando, '
            .'count(*) filter (where assigned_user_id = ?) as meus',
            [TicketStatus::PENDENTE->value, TicketStatus::AGUARDANDO->value, $user->id],
        )->first();

        return [
            'pendentes' => is_int($row['pendentes'] ?? null) ? $row['pendentes'] : 0,
            'aguardando' => is_int($row['aguardando'] ?? null) ? $row['aguardando'] : 0,
            'meus' => is_int($row['meus'] ?? null) ? $row['meus'] : 0,
        ];
    }

    /**
     * Os encerrados recentes que o usuário pode ver, para a aba "Encerrados"; vazio nas outras abas.
     *
     * @return EloquentCollection<int, Ticket>
     */
    private function recentlyClosed(User $user, string $tab, string $search): EloquentCollection
    {
        if ($tab !== 'encerrados') {
            return new EloquentCollection;
        }

        return $this->closedTab($user)
            ->tap(fn (Builder $q) => TicketTextSearch::apply($q, $search))
            ->with(['contact', 'closeReason'])->orderByDesc('closed_at')->orderByDesc('id')->limit(self::CLOSED_TAB_LIMIT)->get();
    }

    /**
     * O conjunto da aba "Encerrados", antes da busca e do limite.
     *
     * @return Builder<Ticket>
     */
    private function closedTab(User $user): Builder
    {
        return Ticket::query()->inHistoryOf($user)->where('closed_at', '>=', now()->subDays(self::CLOSED_TAB_DAYS))
            ->where(fn (Builder $q) => $q->whereNull('closed_reason')->orWhere('closed_reason', '<>', ClosedReason::IMPORTADO->value));
    }

    /** A Fila desenha este contato? Num ticket aberto visível, na aba "Encerrados" ou no ticket aberto na tela (qualquer um que o usuário leia). */
    public function showsContact(User $user, int $contactId, ?int $openTicketId): bool
    {
        // Uma consulta só: o contato tem ticket em algum dos três conjuntos (subconsultas por id: o `visibleTo` do admin não põe condição).
        return Ticket::query()->where('contact_id', $contactId)
            ->where(fn (Builder $any) => $any
                ->whereIn('tickets.id', Ticket::query()->visibleTo($user)->select('tickets.id'))
                ->orWhereIn('tickets.id', $this->closedTab($user)->select('tickets.id'))
                ->when($openTicketId !== null, fn (Builder $q) => $q->orWhereIn('tickets.id', Ticket::query()->readableBy($user)->whereKey($openTicketId)->select('tickets.id'))))
            ->exists();
    }
}
