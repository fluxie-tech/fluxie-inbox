<?php

namespace Tests\Feature\Audit;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit\Auditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

use function array_keys;
use function is_string;
use function str_repeat;

class AuditorTest extends TestCase
{
    use RefreshDatabase;

    public function test_grava_ator_rotulo_ip_assunto_e_detalhe(): void
    {
        $ana = User::factory()->create(['name' => 'Ana Souza', 'email' => 'ana@fluxie.test']);
        request()->server->set('REMOTE_ADDR', '10.9.8.7');

        Auditor::record(AuditAction::UserCreated, $ana, 'Beto', ['role' => 'atendente']);

        $log = AuditLog::query()->sole();
        $this->assertSame('user.created', $log->action);
        $this->assertSame($ana->id, $log->actor_user_id);
        $this->assertSame('Ana Souza <ana@fluxie.test>', $log->actor_label);
        $this->assertSame('Beto', $log->subject);
        $this->assertSame('10.9.8.7', $log->ip);
        $this->assertSame(['role' => 'atendente'], $log->detail);
        $this->assertNotNull($log->created_at);
    }

    public function test_sem_ator_e_com_rotulo_explicito(): void
    {
        Auditor::record(AuditAction::RestoreSucceeded, null, 'backup.dump', ['mode' => 'restore'], 'Admin <admin@fluxie.test>');

        $log = AuditLog::query()->sole();
        $this->assertNull($log->actor_user_id);
        $this->assertSame('Admin <admin@fluxie.test>', $log->actor_label);
    }

    public function test_falha_ao_gravar_nao_lanca_e_vira_aviso_no_log(): void
    {
        Log::spy();

        // Um NAN não vira JSON: o `save()` lança por dentro, e o serviço não pode derrubar quem o chamou.
        Auditor::record(AuditAction::Login, null, 'x', ['quebra' => NAN]);

        $this->assertSame(0, AuditLog::query()->count());
        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context['action'] === 'auth.login' && is_string($context['erro']) && $context['erro'] !== '' && array_keys($context) === ['action', 'erro']);
    }

    public function test_truncamento_conta_caracteres_e_nao_bytes(): void
    {
        Auditor::record(AuditAction::LoginFailed, null, str_repeat('ã', 300), [], str_repeat('ç', 300));

        $log = AuditLog::query()->sole();
        $this->assertSame(str_repeat('ã', 255), $log->subject);
        $this->assertSame(str_repeat('ç', 255), $log->actor_label);
    }
}
