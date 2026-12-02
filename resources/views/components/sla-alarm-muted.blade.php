{{-- Marca discreta de "Alarme do SLA silenciado": só o ícone, o texto fica em title, aria-label e sr-only. --}}
<span {{ $attributes->class('inline-flex shrink-0 items-center text-ink-3') }} data-testid="sla-alarm-muted" title="Alarme do SLA silenciado" role="img" aria-label="Alarme do SLA silenciado"><flux:icon.bell-slash variant="micro" /></span>
