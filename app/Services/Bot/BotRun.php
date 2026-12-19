<?php

namespace App\Services\Bot;

use App\Models\BotSession;
use App\Models\Sector;
use App\Services\Bot\Effects\BotEffects;
use App\Services\Bot\Flow\FlowGraph;
use App\Services\Bot\Flow\NodeData;
use App\Services\Inbox\BusinessHours;
use App\Settings\CompanySettings;
use Closure;

use function is_int;
use function is_scalar;
use function str_starts_with;

/** O contexto de uma execução: sessão, grafo e efeitos, mais o que os blocos precisam (falar, ler e gravar variáveis). */
final class BotRun
{
    public function __construct(
        public readonly BotEngine $engine,
        public readonly BotSession $session,
        public readonly FlowGraph $flow,
        public readonly BotEffects $fx,
    ) {}

    /** @return array<string, string|int|Closure(): string> */
    public function vars(): array
    {
        $custom = [];
        foreach ($this->session->vars as $key => $value) {
            if (is_scalar($value) && ! str_starts_with($key, '_')) {
                $custom[$key] = (string) $value;
            }
        }

        $name = $this->fx->contactName();

        return [
            ...$custom,
            'nome' => $name !== '' ? $name : 'cliente',
            'empresa' => CompanySettings::name(),
            'protocolo' => $this->fx->protocol(),
            'setor' => $this->text('setor'),
            'horario' => fn (): string => app(BusinessHours::class)->summary(),
            'proximo_horario' => fn (): string => app(BusinessHours::class)->nextOpeningLabel(now()),
            'espera' => fn (): string => $this->waitText($this->chosenSector()),
        ];
    }

    /** O `{{espera}}` do setor (a empresa inteira se nulo): fechado, ou com a espera atravessando o fechamento, diz quando abre; aberto usa a mediana recente; o relógio é o dos efeitos. */
    public function waitText(?Sector $sector): string
    {
        $open = $this->fx->isOpen();
        $median = $open ? $this->fx->firstResponseMedian($sector) : null;
        // Aberto, mas a mediana (em expediente) passa do fechamento: o cliente só seria atendido na próxima abertura.
        $answersToday = $open && ! ($median !== null && $this->fx->closesWithin($median));

        return Vars::wait($median, $answersToday, $answersToday ? '' : app(BusinessHours::class)->nextOpeningLabel(now()));
    }

    /** O setor que o cliente escolheu no menu, se ainda existe e recebe tickets; sem escolha, nulo (a conta é da empresa inteira). */
    private function chosenSector(): ?Sector
    {
        $id = $this->get('setor_id');

        return is_int($id) ? Sector::query()->receivingTickets()->find($id) : null;
    }

    public function get(string $key): mixed
    {
        return $this->session->vars[$key] ?? null;
    }

    /** A variável como texto; vazia quando não existe ou não é texto nem número. */
    public function text(string $key): string
    {
        return (new NodeData($this->session->vars))->string($key);
    }

    public function set(string $key, mixed $value): void
    {
        $this->session->vars = [...$this->session->vars, $key => $value];
    }

    /** @param array<string, string|Closure(): string> $extra */
    public function say(string $template, array $extra = []): void
    {
        $this->fx->say(Vars::render($template, [...$this->vars(), ...$extra]));
    }
}
