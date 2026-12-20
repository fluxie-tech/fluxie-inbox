<x-settings-page route="configuracoes.backups" title="Backup" subtitle="Cópia diária do banco (conversas, tickets, contatos e configuração), guardada no RustFS. Os anexos têm cópia à parte.">
<div class="mt-6 grid gap-5" @if ($manual['status'] === 'running') wire:poll.3s @endif>
    <x-panel title="Situação">
        <dl class="text-sm">
            <div class="flex justify-between gap-4 border-b border-line px-4 py-3 last:border-b-0">
                <dt class="text-ink-2">Último backup bom</dt>
                <dd class="tabular-nums text-xs text-ink">{{ $lastSuccess?->format('d/m/Y H:i') ?? 'Nunca' }}</dd>
            </div>
            <div class="flex justify-between gap-4 border-b border-line px-4 py-3 last:border-b-0">
                <dt class="text-ink-2">Backup automático</dt>
                <dd class="tabular-nums text-xs text-ink">todo dia às {{ $hour }}</dd>
            </div>
            <div class="flex justify-between gap-4 border-b border-line px-4 py-3 last:border-b-0">
                <dt class="text-ink-2">Guardados</dt>
                <dd class="text-right tabular-nums text-xs text-ink">{{ $keep['diario'] }} diários, {{ $keep['semanal'] }} semanais e {{ $keep['manual'] }} manuais</dd>
            </div>
            <div class="flex justify-between gap-4 border-b border-line px-4 py-3 last:border-b-0">
                <dt class="text-ink-2">Espaço usado</dt>
                <dd class="text-right tabular-nums text-xs text-ink">{{ number_format($bytes / 1_000_000, 1, ',', '.') }} MB em {{ count($files) }} {{ count($files) === 1 ? 'arquivo' : 'arquivos' }}</dd>
            </div>
            @if ($lastRestore !== null)
                <div class="flex justify-between gap-4 border-b border-line px-4 py-3 last:border-b-0">
                    <dt class="text-ink-2">Última restauração</dt>
                    <dd class="text-right tabular-nums text-xs break-all text-ink">{{ $lastRestore['at']->format('d/m/Y H:i') }} · <span class="font-mono">{{ $lastRestore['file'] }}</span> · {{ $lastRestore['actor'] }}</dd>
                </div>
            @endif
        </dl>
    </x-panel>

    @if ($lastError !== null)
        <div wire:key="backups-last-error" role="alert" class="rounded-xl border border-line bg-surface p-4">
            <x-status-badge tone="danger">Última tentativa falhou</x-status-badge>
            <p class="mt-2 text-sm break-words text-ink-2">{{ $lastError }}</p>
        </div>
    @endif

    @if ($restoring)
        <div wire:key="backups-restoring" role="status" class="rounded-xl border border-line bg-surface p-4">
            <x-status-badge tone="warn">Restauração em andamento</x-status-badge>
            <p class="mt-2 text-sm text-ink-2"><a href="{{ route('restauracao') }}" class="font-medium text-accent-content underline">Acompanhar o andamento</a></p>
        </div>
    @endif

    <x-panel wire:key="backups-run-now" title="Criar backup agora" subtitle="Guarda os {{ $keep['manual'] }} últimos manuais, à parte dos diários e semanais.">
        <div class="p-4">
            <flux:button size="sm" variant="primary" wire:click="runNow" wire:loading.attr="disabled" wire:target="runNow" :disabled="$manual['status'] === 'running'">Criar backup agora</flux:button>
            @if ($manual['status'] === 'running')
                <p class="mt-3 text-sm text-ink-2" role="status">Backup em andamento. Esta tela atualiza sozinha quando terminar.</p>
            @elseif ($manual['status'] === 'done')
                <p class="mt-3 text-sm break-all text-ink-2" role="status">Backup concluído: {{ $manual['file'] }}</p>
            @elseif ($manual['status'] === 'failed')
                <p class="mt-3 text-sm break-words text-danger" role="alert">O backup manual falhou: {{ $manual['error'] }}</p>
            @endif
        </div>
    </x-panel>

    @if ($unreadable)
        <div wire:key="backups-unreadable" role="alert" class="rounded-xl border border-line bg-surface p-4">
            <x-status-badge tone="warn">Bucket ilegível</x-status-badge>
            <p class="mt-2 text-sm text-ink-2">Não foi possível ler o bucket de backups. Confira `BACKUP_BUCKET` e as chaves do RustFS; o motivo está no log do app.</p>
        </div>
    @endif

    @if ($problem !== null)
        <div wire:key="backups-problem-{{ $choices }}" x-data="revealOnRender" role="alert" data-restore-problem class="rounded-xl border border-line bg-surface p-4">
            <x-status-badge tone="danger">Não foi possível seguir</x-status-badge>
            <p class="mt-2 text-sm break-words text-ink-2">{{ $problem }}</p>
        </div>
    @endif

    @if ($source !== null || $target !== null)
        <x-panel wire:key="backups-restore-{{ $choices }}" x-data="revealOnRender" focusable :title="$target !== null ? 'Voltar para o banco guardado' : 'Conferência antes de restaurar'" title-id="restore-check" role="region" aria-labelledby="restore-check">
            <div class="p-4">
                <dl class="divide-y divide-line text-sm">
                    <div class="flex justify-between gap-4 py-2"><dt class="text-ink-2">{{ $target !== null ? 'Banco' : 'Arquivo' }}</dt><dd class="font-mono break-all text-ink">{{ $info['name'] ?? '' }}</dd></div>
                    <div class="flex justify-between gap-4 py-2"><dt class="text-ink-2">{{ $target !== null ? 'Guardado em' : 'Criado em' }}</dt><dd class="tabular-nums text-ink">{{ $info['created'] ?? '' }}</dd></div>
                    @if ($source !== null)
                        <div class="flex justify-between gap-4 py-2"><dt class="text-ink-2">Banco de origem</dt><dd class="font-mono text-ink">{{ $info['database'] ?? '' }}</dd></div>
                        <div class="flex justify-between gap-4 py-2"><dt class="text-ink-2">Versões (servidor / pg_dump)</dt><dd class="font-mono text-ink">{{ $info['server'] ?? '' }} / {{ $info['dump'] ?? '' }}</dd></div>
                        <div class="flex justify-between gap-4 py-2"><dt class="text-ink-2">Compressão</dt><dd class="font-mono text-ink">{{ $info['compression'] ?? '' }}</dd></div>
                    @endif
                    <div class="flex justify-between gap-4 py-2"><dt class="text-ink-2">Tamanho</dt><dd class="tabular-nums text-ink">{{ $info['size'] ?? '' }}</dd></div>
                </dl>

                <p role="alert" class="mt-4 rounded-lg bg-danger-soft px-3 py-2 text-sm text-ink">Tudo o que foi feito depois de {{ $info['created'] ?? '' }} se perde. Isso não pode ser desfeito.</p>

                <div class="mt-4 rounded-lg bg-canvas p-3 text-xs text-ink-2">
                    <p class="font-medium text-ink">O que vai acontecer</p>
                    <ol class="mt-1 list-decimal space-y-0.5 pl-4">
                        @if ($source !== null)
                            <li>Um backup de segurança do banco atual.</li>
                            <li>O arquivo é restaurado num banco novo, com o sistema no ar, e conferido.</li>
                        @endif
                        <li>Alguns segundos em manutenção: o banco atual vira um banco guardado e o novo assume o lugar.</li>
                        <li>O esquema é atualizado e as filas voltam. As mensagens do WhatsApp posteriores ao backup são recuperadas (até {{ config('backup.restore.recover_hours') }} h).</li>
                        <li>O banco anterior fica guardado por {{ config('backup.restore.keep_old_days') }} dias; dá para voltar a ele por aqui.</li>
                    </ol>
                    <p class="mt-2">Quem estiver usando o sistema vê a página de manutenção. Se o seu usuário não existir no banco restaurado, você precisará entrar de novo.</p>
                </div>

                <div class="mt-4 max-w-xs">
                    <flux:input wire:model.live.debounce.250ms="confirm" label="Digite {{ $confirmWord }} para confirmar" autocomplete="off" />
                </div>

                <div class="mt-4 flex flex-wrap gap-2">
                    <flux:button size="sm" variant="danger" wire:click="{{ $target !== null ? 'switchBack' : 'restore' }}" wire:loading.attr="disabled" wire:target="restore,switchBack" :disabled="$confirm !== $confirmWord">
                        {{ $target !== null ? 'Voltar para este banco' : 'Restaurar este backup' }}
                    </flux:button>
                    <flux:button size="sm" wire:click="cancelRestore">Cancelar</flux:button>
                </div>
            </div>
        </x-panel>
    @endif

    @if (count($files) > 0 || ! $unreadable)
        <x-panel wire:key="backups-files" title="Backups guardados">
            @forelse ($files as $file)
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-4 py-3 last:border-b-0">
                    <div class="min-w-0">
                        <p class="font-mono text-sm break-all text-ink">{{ $file->name }}</p>
                        <p class="mt-0.5 text-xs text-ink-3">
                            {{ $file->kind->label() }} · {{ $file->createdAt->format('d/m/Y H:i') }} · {{ number_format($file->size / 1_000_000, 1, ',', '.') }} MB
                            @if ($file->version)<span class="whitespace-nowrap"> · feito na {{ $file->version }}</span>@endif
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <flux:button size="sm" wire:click="chooseBackup('{{ $file->name }}')" wire:loading.attr="disabled" wire:target="chooseBackup">Restaurar</flux:button>
                        <flux:button size="sm" icon="arrow-down-tray" href="{{ route('configuracoes.backups.baixar', $file->name) }}" download>Baixar</flux:button>
                    </div>
                </div>
            @empty
                <x-empty-state icon="circle-stack" title="Nenhum backup ainda." description="O primeiro sai no horário automático, ou use Criar backup agora." />
            @endforelse
        </x-panel>
    @endif

    @if ($allowUpload)
        <x-panel wire:key="backups-upload" title="Restaurar de um arquivo do seu computador" subtitle="Um backup deste sistema (arquivo .dump, até {{ $uploadMaxMb }} MB), por exemplo vindo da cópia da empresa. O arquivo é conferido antes de qualquer coisa.">
            <div class="p-4">
                <p class="text-xs font-medium text-warn">Só envie arquivos de origem confiável: ao restaurar, o PostgreSQL executa o conteúdo do arquivo, e a conferência não protege contra um arquivo forjado de propósito.</p>
                <x-file-picker class="mt-3" wire:model="upload" accept=".dump" aria-label="Arquivo de backup (.dump)" label="Escolher backup" />
                <p wire:loading wire:target="upload" class="mt-2 text-xs text-ink-3" role="status">Enviando e conferindo o arquivo…</p>
                @error('upload')
                    <p class="mt-2 text-xs text-danger" role="alert">{{ $message }}</p>
                @enderror
            </div>
        </x-panel>
    @endif

    @if ($stored !== [])
        <x-panel wire:key="backups-stored" title="Bancos guardados">
            @foreach ($stored as $database)
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-4 py-3 last:border-b-0">
                    <div class="min-w-0">
                        <p class="font-mono text-sm break-all text-ink">{{ $database->name }}</p>
                        <p class="mt-0.5 text-xs text-ink-3">{{ $database->createdAt->format('d/m/Y H:i') }} · {{ number_format($database->bytes / 1_000_000, 1, ',', '.') }} MB</p>
                    </div>
                    <flux:button size="sm" wire:click="chooseStored('{{ $database->name }}')" wire:loading.attr="disabled" wire:target="chooseStored">Voltar para este</flux:button>
                </div>
            @endforeach
        </x-panel>
    @endif
</div>
</x-settings-page>
