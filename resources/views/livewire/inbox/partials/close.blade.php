                {{-- Uma linha (motivo + botões) para não engolir a conversa; o resumo abre sozinho quando o motivo exige e, nos outros casos,
                     fica a um clique ("Adicionar resumo"). --}}
                <form wire:key="panel-close" wire:submit="close" x-data="inboxPanel" x-on:keydown.escape.window="escape" class="space-y-2 border-b border-line bg-surface px-4 py-3">
                    <p class="text-xs text-ink-3">Encerrar {{ $ticket->protocol }}. A próxima mensagem do cliente abre um ticket novo.</p>
                    <div x-data="{ summary: false }" class="space-y-2">
                        <div class="flex flex-wrap items-start gap-2">
                            <div class="w-56">
                                <flux:select size="sm" wire:model.live="closeReasonId" aria-label="Motivo do encerramento" placeholder="Motivo do encerramento">
                                    @foreach ($closeReasons as $closeReason)
                                        <flux:select.option :value="$closeReason->id">{{ $closeReason->name }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                                <flux:error name="closeReasonId" />
                            </div>
                            <flux:button type="submit" variant="primary" size="sm">Encerrar ticket</flux:button>
                            <flux:button type="button" size="sm" variant="subtle" x-on:click="close">Cancelar</flux:button>
                            @unless ($summaryRequired)
                                <flux:button type="button" size="sm" variant="ghost" icon="plus" x-show="! summary" x-on:click="summary = true" class="ms-auto">Adicionar resumo</flux:button>
                            @endunless
                        </div>
                        <div data-testid="close-summary" @unless ($summaryRequired || $errors->has('closeSummary')) x-show="summary" x-cloak @endunless>
                            <flux:textarea wire:model="closeSummary" rows="2" resize="vertical" label="Resumo do atendimento" placeholder="O que foi pedido e o que ficou combinado" maxlength="500" :description:trailing="($summaryRequired ? 'Obrigatório para este motivo.' : 'Opcional.').' Aparece no histórico do contato e na auditoria.'" />
                        </div>
                    </div>
                </form>
