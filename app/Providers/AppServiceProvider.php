<?php

namespace App\Providers;

use App\Livewire\Hooks\RenderIfAnyCallRenders;
use App\Models\User;
use App\Services\Waha\WebhookSignature;
use App\Support\LazyLoadingWatch;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // No `register` e não no `boot`: o Livewire só liga os ganchos no boot dele, e este precisa vir antes do SupportEvents,
        // que roda o listener de `__dispatch` dentro do `call`.
        Livewire::componentHook(RenderIfAnyCallRenders::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureGates();
        $this->configureRateLimiting();
        $this->configureDevCommands();
    }

    /** O `php artisan dev` sobe `queue:listen` sem `--queue`, e a fila `realtime` não rodaria: usa a mesma lista do README. */
    protected function configureDevCommands(): void
    {
        if (! app()->isLocal()) {
            return;
        }

        // Mesmo nome do padrão: o registro do app (prioridade maior) o substitui.
        DevCommands::artisan('queue:listen --tries=1 --timeout=0 --queue=outbound,inbound,realtime,default,google,history,media,bot', 'queue');
    }

    protected function configureRateLimiting(): void
    {
        // Todo o tráfego do WAHA chega do mesmo IP interno e vem em rajada (importação, recuperação, presença): um teto por IP dava 429
        // em evento legítimo e perdia mensagem. Só a assinatura inválida conta; quem tem a assinatura certa nunca é limitado.
        // Custo: um WAHA descontrolado não tem freio aqui (a fila absorve).
        RateLimiter::for('webhook', fn (Request $request) => WebhookSignature::valid($request)
            ? Limit::none()
            : Limit::perMinute(config()->integer('security.webhook_invalid_per_minute'))->by('webhook-invalid:'.$request->ip()));

        // O navegador manda um por minuto; a folga cobre várias abas e aparelhos da mesma pessoa.
        RateLimiter::for('activity', fn (Request $request) => Limit::perMinute(config()->integer('security.activity_per_minute'))->by('activity:'.$request->user()?->id));

        RateLimiter::for('csp-report', fn (Request $request) => Limit::perMinute(config()->integer('security.csp_report_per_minute'))->by('csp-report:'.$request->ip()));
    }

    protected function configureGates(): void
    {
        Gate::define('admin', fn (User $user): bool => $user->isAdmin());
        Gate::define('supervisor', fn (User $user): bool => $user->canSeeAllSectors());
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        LazyLoadingWatch::enable(app()->isProduction());

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols() // sem ->uncompromised(): o sistema não consulta serviço de terceiros (decisão do dono)
            : null,
        );
    }
}
