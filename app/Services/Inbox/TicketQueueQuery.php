<?php

namespace App\Services\Inbox;

use App\Enums\ClosedReason;
use App\Enums\QueueSort;
use App\Enums\TagScope;
use App\Enums\TicketStatus;
use App\Models\Message;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Alerts\AlertRecipients;
use App\Support\TagList;
use App\Support\TicketQueue;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

use function assert;
use function in_array;
use function is_int;
use function is_string;
use function trim;

/**
 * Tudo o que a Fila lê do banco para se desenhar: a lista aberta, as abas, os encerrados recentes, a presença do cliente e as etiquetas.
 */
final class TicketQueueQuery
{
    /** Prévia da lista: o texto ou, quando não há, o nome do tipo de conteúdo; "Você: " na frente de toda mensagem de saída (equipe, celular da empresa e automação). */
    private const PREVIEW_SQL = "case when direction = 'out' then 'Você: ' else '' end || case when revoked_at is not null then 'Apagada · ' else '' end || "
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
     * encerrados recentes, as etiquetas e o "digitando…" do cliente. O que é só da conversa aberta (cabeçalho, resumo) fica com o `Inbox`.
     *
     * @return array{contactTags: Collection<int, Tag>, ticketTags: Collection<int, Tag>, list: EloquentCollection<int, Ticket>, closed: EloquentCollection<int, Ticket>, clientPresence: array<int, string>, tabCounts: array{aguardando: int, meus: int, automacao: int}, urgency: array{waiting: int, overdue: int, oldestSince: ?CarbonImmutable}, showSector: bool, showChannel: bool}
     */
    public function queue(User $user, string $tab, ?int $tagId, string $search, QueueSort $sort, bool $bot = false): array
    {
        // O botão "Na automação" só existe em Todos e Aguardando: ligado, a lista são só os tickets da Automação (busca e etiqueta valem, a aba não).
        $list = $this->open($user, $tab, $tagId, $search, $sort, pending: $bot && in_array($tab, ['todos', 'aguardando'], true));
        $tags = Tag::query()->get();

        return [
            'contactTags' => TagList::sortedByName($tags->where('scope', TagScope::CONTATO)),
            'ticketTags' => TagList::sortedByName($tags->where('scope', TagScope::CONVERSA)),
            'list' => $list,
            'closed' => $this->recentlyClosed($user, $tab, $search),
            // "Digitando…" do cliente guardado no Redis: quem abre a tela, ou ganha um cartão num redesenho, no meio da digitação já o vê
            // (o `queuePresence` semeia de novo quando o atributo muda; os avisos seguintes vêm pelo Reverb).
            'clientPresence' => app(ClientPresence::class)->states($list->modelKeys()),
            'tabCounts' => $this->counts($user),
            'urgency' => $this->urgency($user),
            'showSector' => QueueOverview::showSector($list),
            // O selo do número só ajuda quando há mais de um número ativo.
            'showChannel' => ChannelNumber::isShown(),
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
            'showChannel' => ChannelNumber::isShown(),
        ];
    }

    /**
     * Os abertos que o usuário vê: ou os que estão na Automação (`$pending`, sempre do mais recente: a ordem não vale ali), ou os outros, que a aba ainda filtra.
     *
     * @return EloquentCollection<int, Ticket>
     */
    private function open(User $user, string $tab, ?int $tagId, string $search, QueueSort $sort, bool $pending): EloquentCollection
    {
        $sort = $pending ? QueueSort::RECENTE : $sort;

        // Com texto na busca a Automação entra mesmo com o botão desligado (quem procura um nome não pode ouvir "nada encontrado" por causa dela); em Meus nunca.
        $searching = trim($search) !== '' && $tab !== 'meus';

        return Ticket::query()
            ->open()
            ->visibleTo($user)
            ->with(['contact.tags', 'channel', 'tags', 'assignee', 'sector'])
            ->tap(fn (Builder $q) => TicketQueue::withUnread($q))
            ->addSelect(['preview' => Message::query()
                ->selectRaw(self::PREVIEW_SQL)->whereColumn('ticket_id', 'tickets.id')->orderByDesc('sent_at')->orderByDesc('id')->limit(1)])
            ->when($pending,
                fn (Builder $q) => $q->where('status', TicketStatus::PENDENTE->value),
                fn (Builder $q) => $q->when(! $searching, fn (Builder $q) => $q->where('status', '<>', TicketStatus::PENDENTE->value))
                    ->when($tab === 'aguardando', fn (Builder $q) => $q->whereIn('status', $searching ? [TicketStatus::AGUARDANDO->value, TicketStatus::PENDENTE->value] : [TicketStatus::AGUARDANDO->value]))
                    ->when($tab === 'meus', fn (Builder $q) => $q->where('assigned_user_id', $user->id)))
            ->tap(function (Builder $q) use ($tagId): void {
                if ($tagId !== null) {
                    TicketQueue::withTag($q, $tagId);
                }
            })
            ->tap(fn (Builder $q) => TicketTextSearch::apply($q, $search))
            // Mais urgente: quem espera resposta vem antes (o mais antigo primeiro); quem já foi respondido segue pela última mensagem do cliente.
            // Mais recente: só a última mensagem do cliente.
            ->when($sort === QueueSort::URGENTE,
                fn (Builder $q) => $q->orderByRaw('waiting_since is null')->orderBy('waiting_since')->orderByRaw('coalesce(last_inbound_at, opened_at) desc')->orderBy('id'),
                fn (Builder $q) => $q->orderByRaw('coalesce(last_inbound_at, opened_at) desc')->orderByDesc('id'))
            ->get();
    }

    /**
     * As contagens das abas e do botão "Na automação" numa consulta só. `visible` marca, por ticket aberto, se `visibleTo` o deixa ver; o `meus` conta por
     * `assigned_user_id` mesmo fora do que o usuário vê (inativo, por exemplo), mas sem os da Automação: a lista de Meus não os mostra.
     *
     * @return array{aguardando: int, meus: int, automacao: int}
     */
    public function counts(User $user): array
    {
        $open = Ticket::query()->open()->select('status', 'assigned_user_id')->addSelect(['visible' => Ticket::query()
            ->from('tickets', 'seen')->visibleTo($user)->selectRaw('true')->whereColumn('seen.id', 'tickets.id')]);

        $row = (array) DB::query()->fromSub($open, 'open')->selectRaw(
            'count(*) filter (where status = ? and visible) as aguardando, '
            .'count(*) filter (where assigned_user_id = ? and status <> ?) as meus, '
            .'count(*) filter (where status = ? and visible) as automacao',
            [TicketStatus::AGUARDANDO->value, $user->id, TicketStatus::PENDENTE->value, TicketStatus::PENDENTE->value],
        )->first();

        // O agregado sem `group by` sempre devolve uma linha, com as três contagens.
        assert(is_int($row['aguardando']) && is_int($row['meus']) && is_int($row['automacao']));

        return ['aguardando' => $row['aguardando'], 'meus' => $row['meus'], 'automacao' => $row['automacao']];
    }

    /**
     * O resumo de urgência: quem espera resposta, quantos estão fora do SLA (a contagem do sino e do selo do menu: só os do usuário, sem os de alarme silenciado;
     * o cartão continua com o tempo em vermelho) e desde quando o mais antigo espera. Não depende de aba, busca nem etiqueta.
     *
     * @return array{waiting: int, overdue: int, oldestSince: ?CarbonImmutable}
     */
    public function urgency(User $user): array
    {
        $row = (array) Ticket::query()->awaiting()->visibleTo($user)
            ->selectRaw('count(*) as waiting, min(waiting_since) as oldest')
            ->toBase()->first();

        assert(is_int($row['waiting']));

        return [
            'waiting' => $row['waiting'],
            // A mesma contagem do sino e do selo do menu (AlertRecipients): um número só, sem regra própria.
            'overdue' => app(AlertRecipients::class)->breachedFor($user)->count(),
            'oldestSince' => is_string($row['oldest'] ?? null) ? CarbonImmutable::parse($row['oldest']) : null,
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
