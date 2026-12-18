<?php

namespace Tests\Feature\Providers;

use App\Providers\DevCommandsServiceProvider;
use Illuminate\Foundation\DevCommands;
use ReflectionProperty;
use Tests\TestCase;

/** O `php artisan dev` local sobe o worker com todas as filas, inclusive a `realtime`. */
class DevCommandsServiceProviderTest extends TestCase
{
    private mixed $comandosAntes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->comandosAntes = (new ReflectionProperty(DevCommands::class, 'commands'))->getValue();
    }

    protected function tearDown(): void
    {
        // `DevCommands` guarda os comandos em estático: sem restaurar, o que o teste registra vaza para os seguintes.
        (new ReflectionProperty(DevCommands::class, 'commands'))->setValue(null, $this->comandosAntes);

        parent::tearDown();
    }

    private function comandoDaFila(): string
    {
        foreach (DevCommands::commands() as $comando) {
            if ($comando['name'] === 'queue') {
                return $comando['command'];
            }
        }

        $this->fail('O comando queue não está registrado.');
    }

    public function test_ambiente_local_registra_o_worker_com_a_fila_realtime(): void
    {
        $this->app['env'] = 'local';

        (new DevCommandsServiceProvider($this->app))->boot();

        $this->assertStringContainsString('--queue=outbound,inbound,realtime,default', $this->comandoDaFila());
    }

    public function test_fora_do_ambiente_local_nao_registra_nada(): void
    {
        DevCommands::artisan('queue:listen --marcador-anterior', 'queue');
        $this->app['env'] = 'production';

        (new DevCommandsServiceProvider($this->app))->boot();

        $this->assertStringContainsString('--marcador-anterior', $this->comandoDaFila());
    }
}
