<?php

namespace App\Livewire\Search;

use App\Models\Contact;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Search\PaletteActions;
use App\Support\AccentFold;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;
use Livewire\Component;

use function addcslashes;
use function array_keys;
use function array_map;
use function assert;
use function implode;
use function is_array;
use function mb_substr;
use function preg_split;
use function trim;

/** A busca Ctrl+K: protocolos de ticket, contatos e ações (ir para uma tela, assumir, encerrar, nova conversa), sempre pelo que o usuário já pode ver (nada aqui amplia acesso). */
class Palette extends Component
{
    private const LIMIT = 5;

    public string $q = '';

    /** O ticket aberto na tela, dito pelo navegador: não é confiável, `PaletteActions` só o usa se o usuário o lê. */
    public ?int $ticketId = null;

    /** Texto colado além do limite é cortado no servidor: o termo vai num ILIKE. */
    public function updatedQ(): void
    {
        $this->q = mb_substr($this->q, 0, 100);
    }

    /** O trecho digitado, em 600 sobre accent-soft com texto ink (contraste nos dois temas; só o 600 não se distinguia no escuro), dentro do texto de um resultado. Cada pedaço é escapado antes de entrar no HTML (nome de contato é texto do cliente). */
    public function highlight(string $text): HtmlString
    {
        $term = trim($this->q);
        $parts = $term === '' ? [$text] : preg_split('/('.AccentFold::pattern($term).')/iu', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        // Só falha por limite do PCRE; o texto vem do banco (UTF-8 válido) e o termo é escapado.
        assert(is_array($parts));

        return new HtmlString(implode('', array_map(
            fn (string $part, int $i): string => $i % 2 === 1 ? '<b class="rounded-sm bg-accent-soft font-semibold text-ink">'.e($part).'</b>' : e($part),
            $parts,
            array_keys($parts),
        )));
    }

    /** @return array{tickets: array<int, array{label: string, detail: string, url: string}>, contacts: array<int, array{label: string, detail: string, url: string}>, actions: list<array{label: string, url?: string, action?: string, phone?: string, ticket?: int}>} */
    public function results(): array
    {
        $user = auth()->user();
        assert($user instanceof User);

        $term = trim($this->q);

        return [
            'tickets' => $term === '' ? [] : $this->tickets($user, $term),
            'contacts' => $term === '' || ! $user->active ? [] : $this->contacts($term),
            'actions' => app(PaletteActions::class)->for($user, $term, $this->ticketId),
        ];
    }

    /** @return array<int, array{label: string, detail: string, url: string}> */
    private function contacts(string $term): array
    {
        return Contact::query()->search($term)->orderBy('name')->limit(self::LIMIT)->get()
            ->map(fn (Contact $contact) => ['label' => $contact->label(), 'detail' => $contact->phoneLabel(), 'url' => route('contatos', ['contato' => $contact->id])])
            ->all();
    }

    /** @return array<int, array{label: string, detail: string, url: string}> */
    private function tickets(User $user, string $term): array
    {
        $like = '%'.addcslashes($term, '%_\\').'%';

        return Ticket::query()->readableBy($user)->whereRaw('protocol ilike ?', [$like])->with('contact')->orderByRaw('lower(protocol) = lower(?) desc', [$term])->latest('opened_at')->limit(self::LIMIT)->get()
            ->map(function (Ticket $ticket): array {
                // `tickets.contact_id` é NOT NULL com chave estrangeira: o contato existe sempre.
                assert($ticket->contact instanceof Contact);

                return ['label' => "{$ticket->protocol}", 'detail' => $ticket->contact->label(), 'url' => route('inbox', ['ticket' => $ticket->id])];
            })
            ->all();
    }

    public function render(): View
    {
        return view('livewire.search.palette', ['results' => $this->results(), 'searching' => trim($this->q) !== '']);
    }
}
