<?php

namespace Tests\Unit;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Support\AuditLogText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AuditLogTextTest extends TestCase
{
    /** @return array<string, array{AuditAction, array<string, mixed>, string}> */
    public static function frases(): array
    {
        $atendente = UserRole::ATENDENTE->label();

        return [
            'usuário criado com papel' => [AuditAction::UserCreated, ['role' => 'atendente'], "Beto ({$atendente})"],
            'usuário alterado ignora o que não é texto' => [AuditAction::UserUpdated, ['fields' => [5, 'email', 'bogus', 'max_tickets']], 'Beto (e-mail, limite de conversas)'],
            'restauração concluída com mensagem' => [AuditAction::RestoreSucceeded, ['message' => 'Tudo certo.'], 'Beto · Tudo certo.'],
            'restauração falhou com mensagem' => [AuditAction::RestoreFailed, ['message' => 'Sem espaço.'], 'Beto · Sem espaço.'],
            'SLA só com minutos em número' => [AuditAction::SlaUpdated, ['minutos' => 15], '15 min'],
            'SLA só com meta em texto' => [AuditAction::SlaUpdated, ['meta' => '85'], 'meta de 85%'],
        ];
    }

    /** @param  array<string, mixed>  $detail */
    #[DataProvider('frases')]
    public function test_detalhe_da_auditoria(AuditAction $acao, array $detail, string $esperado): void
    {
        $log = new AuditLog(['action' => $acao->value, 'actor_label' => 'Ana', 'subject' => 'Beto', 'detail' => $detail]);

        $this->assertSame($esperado, AuditLogText::detail($log));
    }
}
