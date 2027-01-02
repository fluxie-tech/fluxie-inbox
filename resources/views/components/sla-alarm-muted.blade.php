{{-- Marca discreta de "Alarme do SLA silenciado": só o ícone, o texto fica em title, aria-label e sr-only. --}}
<span {{ $attributes->class('inline-flex shrink-0 items-center text-ink-3') }} data-testid="sla-alarm-muted" title="Alarme de atraso silenciado" role="img" aria-label="Alarme de atraso silenciado"><flux:icon.bell-slash variant="micro" /></span>
