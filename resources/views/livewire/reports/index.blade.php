<section class="mx-auto w-full max-w-[120rem] space-y-6 max-lg:p-0 p-6">
    <x-page-header title="Relatórios" title-on-bar :subtitle="'Atendimento e SLA de primeira resposta ('.$sla.' min, contado no horário de expediente), a partir de '.$from->format('d/m/Y').'.'" />

    {{-- Fixo ao rolar: abaixo da barra de cima no celular (`--top-bar-h` é 0 a partir de lg). --}}
    <div class="sticky top-(--top-bar-h) z-10 -mx-1 bg-surface px-1 py-2">
        <flux:radio.group wire:model.live="period" variant="segmented" size="sm" aria-label="Período" class="w-fit" data-test="reports-period" x-data="tabIndicator">
            <span data-tab-indicator aria-hidden="true" hidden wire:ignore></span>
            @foreach (\App\Livewire\Reports\Index::PERIODS as $value => $label)
                <flux:radio :value="$value" :label="$label" />
            @endforeach
        </flux:radio.group>
    </div>

    {{-- Troca de período: o esqueleto cobre a área visível no formato do que vem (números e painéis), sem spinner de página. --}}
    <x-loading-region target="period" class="min-h-[40rem]">
    <x-slot:skeleton>
        <div class="w-full space-y-6">
            <x-skeleton-rows shape="stats" />
            <x-skeleton-rows shape="cards" :rows="3" />
        </div>
    </x-slot:skeleton>

    <div class="space-y-6">
    {{-- Duas colunas já no celular: os números cabem na primeira tela em vez de ocupá-la inteira. Linha de cima, o período; a de baixo, agora. --}}
    <dl class="grid grid-cols-2 gap-3 lg:grid-cols-3">
        <x-stat label="Atendimentos" :value="number_format($data['opened'], 0, ',', '.')" :note="$notes['opened']['text'] ?? null" :trend="$notes['opened']['direction'] ?? null" :better="$notes['opened']['better'] ?? null" />
        <x-stat label="Primeira resposta (mediana)" :value="\App\Livewire\Reports\Index::duration($data['median_seconds'])" :note="$notes['median']['text'] ?? null" :trend="$notes['median']['direction'] ?? null" :better="$notes['median']['better'] ?? null" />
        <x-stat label="SLA cumprido" :value="$data['sla_percent'] === null ? '—' : number_format($data['sla_percent'], 1, ',', '.').'%'" :note="$notes['sla']['text'] ?? ($data['closed_replies'] > 0 ? ($data['closed_replies'] === 1 ? '1 resposta com a empresa fechada não conta' : $data['closed_replies'].' respostas com a empresa fechada não contam') : null)" :trend="$notes['sla']['direction'] ?? null" :better="$notes['sla']['better'] ?? null" />
        <x-stat label="Esperando resposta agora" :value="$data['waiting_now']" :note="$data['oldest_waiting'] === null ? null : 'mais antiga há '.\App\Support\WaitLabel::narrow($data['oldest_waiting'], now())" />
        <x-stat
            label="Sem resposta além do SLA"
            :value="$data['overdue']"
            :note="$schedulerStale ? 'desatualizado: verificador parado' : ($data['overdue'] === 1 ? '1 ticket vencido agora' : $data['overdue'].' tickets vencidos agora')"
            :tone="$schedulerStale ? 'muted' : ($data['overdue'] > 0 ? 'danger' : null)" />
        <x-stat label="Respondidos, aguardam o cliente" :value="$data['answered_now']" />
    </dl>

    @if ($schedulerStale)
        <div class="rounded-xl border border-warn-line bg-warn-soft p-4 text-sm text-warn" role="alert">
            O verificador de SLA não roda há mais de 3 minutos. Os alertas de espera podem estar atrasados.
        </div>
    @endif

    {{-- Células com `px-4!`: o Flux zera o padding da primeira e da última coluna, e aqui a tabela encosta nas bordas do painel. --}}
    <x-panel title="Aguardando resposta além do SLA" subtitle="Clientes esperando resposta humana, perto de estourar ou já estourados (só conta o horário de funcionamento).">

        @if ($data['waiting'] === [])
            <x-empty-state icon="clock" title="Ninguém perto nem além do SLA agora." />
        @else
            {{-- Padrão `.table-cards` (docs/ui-botoes.md): abaixo de `lg` cada espera é um card (nada corta a 390 nem a 768); de `lg` para cima as colunas cabem sem rolar. --}}
            <div class="overflow-x-auto max-lg:p-4">
                <flux:table role="table" aria-label="Aguardando resposta além do SLA" class="table-cards w-full">
                    <thead role="rowgroup" class="bg-canvas" data-flux-columns><tr role="row">
                        <flux:table.column role="columnheader" class="lg:px-4! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">Cliente</span></flux:table.column>
                        {{-- Larguras medidas nas fontes: data mono de 14 px = 92 px, selo "Perto de estourar" = 128 px (mais o px-4 da célula). --}}
                        <flux:table.column role="columnheader" class="lg:w-24 lg:px-4! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">Setor</span></flux:table.column>
                        <flux:table.column role="columnheader" class="lg:w-28 lg:px-4! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">Responsável</span></flux:table.column>
                        <flux:table.column role="columnheader" class="lg:w-32 lg:px-4! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">Esperando desde</span></flux:table.column>
                        <flux:table.column role="columnheader" class="lg:w-32 lg:px-4! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">Limite</span></flux:table.column>
                        <flux:table.column role="columnheader" class="lg:w-40 lg:px-4! border-line! whitespace-normal"><span class="text-xs font-semibold text-ink-3">Situação</span></flux:table.column>
                    </tr></thead>
                    <flux:table.rows role="rowgroup">
                        @foreach ($data['waiting'] as $row)
                            <flux:table.row role="row">
                                <flux:table.cell role="cell" class="lg:px-4! lg:py-[11px] border-line!"><a href="{{ route('inbox', ['ticket' => $row['id']]) }}" wire:navigate class="block min-h-6 truncate text-sm leading-6 text-ink underline-offset-2 hover:underline [@media(hover:none)]:leading-11" title="{{ $row['contact'] }}">{{ $row['contact'] }}</a></flux:table.cell>
                                <flux:table.cell role="cell" class="lg:px-4! lg:py-[11px] border-line!"><span class="table-cards-label" aria-hidden="true">Setor</span><span class="truncate text-sm text-ink-2 max-lg:inline-block max-lg:align-bottom lg:block" title="{{ $row['sector'] ?? 'Fila geral' }}">{{ $row['sector'] ?? 'Fila geral' }}</span></flux:table.cell>
                                <flux:table.cell role="cell" class="lg:px-4! lg:py-[11px] border-line!"><span class="table-cards-label" aria-hidden="true">Responsável</span><span class="truncate text-sm text-ink-2 max-lg:inline-block max-lg:align-bottom lg:block" title="{{ $row['agent'] ?? '—' }}">{{ $row['agent'] ?? '—' }}</span></flux:table.cell>
                                <flux:table.cell role="cell" class="lg:px-4! lg:py-[11px] border-line!"><span class="table-cards-label" aria-hidden="true">Esperando desde</span><span class="tabular-nums text-sm text-ink-2">{{ $row['since']->timezone(config('app.display_timezone'))->format('d/m H:i') }}</span></flux:table.cell>
                                <flux:table.cell role="cell" class="lg:px-4! lg:py-[11px] border-line!"><span class="table-cards-label" aria-hidden="true">Limite</span><span class="tabular-nums text-sm text-ink-2">{{ $row['due']->timezone(config('app.display_timezone'))->format('d/m H:i') }}</span></flux:table.cell>
                                <flux:table.cell role="cell" class="lg:px-4! lg:py-[11px] border-line!">
                                    <x-status-badge :tone="$row['state'] === 'estourou' ? 'danger' : 'warn'">{{ $row['state'] === 'estourou' ? 'SLA estourado' : 'Perto de estourar' }}</x-status-badge>
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            </div>
            @if ($data['waiting_more'] > 0)
                <p class="border-t border-line px-4 py-3 text-xs text-ink-3">e mais {{ $data['waiting_more'] }}</p>
            @endif
        @endif
    </x-panel>

    <x-panel title="SLA cumprido por dia" :subtitle="'Respostas dentro de '.$sla.' min, por dia de abertura. A faixa verde é a meta de '.$target.'%.'">
        <div class="p-4">
            @if ($trend === null)
                <x-empty-state icon="chart-bar" title="Escolha 7 ou 30 dias para ver a tendência." />
            @elseif (collect($trend)->whereNotNull('percent')->isEmpty())
                <x-empty-state icon="chart-bar" title="Sem respostas medidas no período." />
            @else
                <x-trend-chart caption="SLA cumprido por dia" :points="$trend" :target="$target" />
            @endif
        </div>
    </x-panel>

    <x-panel title="Mensagens recebidas por hora" subtitle="Quando os clientes escrevem, por dia da semana e hora (Brasília). O traço verde marca o horário de atendimento.">
        <div class="p-4">
            <x-heatmap caption="Mensagens recebidas por dia da semana e hora" :rows="$heatmap['rows']" :max="$heatmap['max']" />
        </div>
    </x-panel>

    <div data-testid="split-grid" class="grid gap-6 2xl:grid-cols-2 2xl:items-start">
        <x-panel title="Motivos de encerramento" subtitle="Os encerrados do período pelo motivo escolhido; sem motivo, por quem encerrou (atendente, Automação ou inatividade).">
            <div class="p-4">
                @if ($data['by_reason'] === [])
                    <x-empty-state icon="chart-bar" title="Nenhum encerrado no período." />
                @else
                    <x-bar-chart data-testid="reason-volume" class="max-w-[560px]" caption="Motivos de encerramento" :rows="collect($data['by_reason'])->map(fn ($row) => ['label' => $row['name'], 'value' => $row['count']])->all()" />
                @endif
            </div>
        </x-panel>

        <x-panel title="Volume por etiqueta e por canal" subtitle="Tickets do período por etiqueta da conversa e por número de WhatsApp.">
            <div class="space-y-4 p-4">
                @if ($data['by_tag'] === [] && $data['by_channel'] === [])
                    <x-empty-state icon="chart-bar" title="Nenhum ticket no período." />
                @else
                    @if ($data['by_tag'] !== [])
                        <x-bar-chart data-testid="tag-volume" class="max-w-[560px]" caption="Volume por etiqueta" :rows="collect($data['by_tag'])->map(fn ($row) => ['label' => $row['name'], 'value' => $row['count']])->all()" />
                    @endif
                    <x-bar-chart data-testid="channel-volume" class="max-w-[560px] border-t border-line" caption="Volume por canal" :rows="collect($data['by_channel'])->map(fn ($row) => ['label' => $row['name'], 'value' => $row['count']])->all()" />
                @endif
            </div>
        </x-panel>

        <x-panel title="Volume por setor">
            <div class="p-4">
                @if ($data['by_sector'] === [])
                    <x-empty-state icon="chart-bar" title="Nenhum ticket no período." />
                @else
                    <x-bar-chart data-testid="sector-volume" class="max-w-[560px]" caption="Volume por setor" :rows="collect($data['by_sector'])->map(fn ($row) => ['label' => $row['name'], 'value' => $row['count']])->all()" />
                @endif
            </div>
        </x-panel>

        <x-panel title="Desempenho por atendente" :subtitle="'1ª resposta mediana contra o SLA de '.$sla.' min, assumidos e encerrados no período. Tempos em horário de expediente.'">
            {{-- Sem atendimentos não há tabela: o estado vazio ocupa a largura do painel, inclusive no celular. --}}
            @if (collect($data['by_agent'])->isEmpty())
                <x-empty-state icon="chart-bar" title="Nenhum atendimento no período." />
            @else
            {{-- Uma lista por atendente (antes, tabela que rolava de lado no celular e gráfico repetindo a mesma mediana): a barra da 1ª resposta
                 mediana contra o SLA e, sob o nome, assumidos e encerrados. --}}
            <div class="p-4">
                <x-agent-chart caption="Desempenho por atendente" :rows="collect($data['by_agent'])->map(fn ($row) => ['name' => $row['name'], 'seconds' => $row['median_seconds'], 'detail' => $row['assigned'].' '.($row['assigned'] === 1 ? 'assumido' : 'assumidos').' · '.$row['closed'].' '.($row['closed'] === 1 ? 'encerrado' : 'encerrados')])->all()" :sla-seconds="$sla * 60" />
            </div>
            @endif
        </x-panel>
    </div>
    </div>
    </x-loading-region>
</section>
