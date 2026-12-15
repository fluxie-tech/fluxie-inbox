<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class PasskeyRateLimitTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, mixed> $payload */
    private function login(array $payload): int
    {
        return $this->postJson('/passkeys/login', $payload)->getStatusCode();
    }

    public function test_o_11o_login_com_a_mesma_credencial_no_mesmo_minuto_responde_429(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->assertNotSame(429, $this->login(['credential' => ['id' => 'abc']]), "tentativa {$i}");
        }

        $this->assertSame(429, $this->login(['credential' => ['id' => 'abc']]));
        $this->assertNotSame(429, $this->login(['credential' => ['id' => 'outra']]), 'outra credencial tem a própria cota');
    }

    public function test_sem_credencial_a_chave_da_cota_e_a_sessao_e_o_ip(): void
    {
        $request = Request::create('/passkeys/login', 'POST', [], [], [], ['REMOTE_ADDR' => '203.0.113.7']);
        $request->setLaravelSession(app('session.store'));

        $limit = RateLimiter::limiter('passkeys')($request);

        $this->assertSame(app('session.store')->getId().'|203.0.113.7', $limit->key);
        $this->assertSame(10, $limit->maxAttempts);
    }
}
