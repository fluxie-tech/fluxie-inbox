<?php

namespace Tests\Feature\Providers;

use App\Providers\AppServiceProvider;
use App\Support\LazyLoadingWatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AppServiceProviderTest extends TestCase
{
    use RefreshDatabase;

    public function test_em_producao_os_comandos_destrutivos_do_banco_se_recusam(): void
    {
        $this->app['env'] = 'production';

        try {
            (new AppServiceProvider($this->app))->boot();

            $this->artisan('db:wipe')->expectsOutputToContain('prohibited')->assertFailed();
        } finally {
            $this->app['env'] = 'testing';
            DB::prohibitDestructiveCommands(false);
            LazyLoadingWatch::enable(false);
        }
    }
}
