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
            'usuário criado sem papel' => [AuditAction::UserCreated, [], 'Ana criou o usuário Beto'],
            'usuário criado com papel desconhecido' => [AuditAction::UserCreated, ['role' => 'xx'], 'Ana criou o usuário Beto'],
            'usuário criado com papel que não é texto' => [AuditAction::UserCreated, ['role' => 5], 'Ana criou o usuário Beto'],
            'usuário criado com papel' => [AuditAction::UserCreated, ['role' => 'atendente'], "Ana criou o usuário Beto ({$atendente})"],
            'usuário alterado sem campos' => [AuditAction::UserUpdated, [], 'Ana alterou o usuário Beto'],
            'usuário alterado com campos que não é lista' => [AuditAction::UserUpdated, ['fields' => 'name'], 'Ana alterou o usuário Beto'],
            'usuário alterado só com campo desconhecido' => [AuditAction::UserUpdated, ['fields' => ['bogus']], 'Ana alterou o usuário Beto'],
            'usuário alterado ignora o que não é texto' => [AuditAction::UserUpdated, ['fields' => [5, 'email', 'bogus', 'max_tickets']], 'Ana alterou o usuário Beto (e-mail, limite de conversas)'],
            'papel trocado com papel desconhecido' => [AuditAction::UserRoleChanged, ['from' => 'xx', 'to' => 'supervisor'], 'Ana mudou o papel de Beto: ? → '.UserRole::SUPERVISOR->label()],
            'papel trocado sem os papéis' => [AuditAction::UserRoleChanged, [], 'Ana mudou o papel de Beto: ? → ?'],
            'restauração concluída sem mensagem' => [AuditAction::RestoreSucceeded, [], 'Restauração concluída (Beto), pedida por Ana.'],
            'restauração concluída com mensagem' => [AuditAction::RestoreSucceeded, ['message' => 'Tudo certo.'], 'Restauração concluída (Beto), pedida por Ana. Tudo certo.'],
            'restauração falhou sem mensagem' => [AuditAction::RestoreFailed, [], 'Restauração falhou (Beto), pedida por Ana.'],
            'restauração falhou com mensagem' => [AuditAction::RestoreFailed, ['message' => 'Sem espaço.'], 'Restauração falhou (Beto), pedida por Ana. Sem espaço.'],
            'restauração com mensagem que não é texto' => [AuditAction::RestoreFailed, ['message' => ['x']], 'Restauração falhou (Beto), pedida por Ana.'],
            'atualização desfeita sem mensagem' => [AuditAction::UpdateReverted, [], 'Atualização para Beto desfeita, pedida por Ana.'],
            'atualização falhou sem mensagem' => [AuditAction::UpdateFailed, [], 'Atualização para Beto falhou, pedida por Ana.'],
            'mensagem em número' => [AuditAction::UpdateFailed, ['message' => 42], 'Atualização para Beto falhou, pedida por Ana. 42'],
            'SLA só com minutos em número' => [AuditAction::SlaUpdated, ['minutos' => 15], 'Ana alterou o SLA: 15 min'],
            'SLA só com meta em texto' => [AuditAction::SlaUpdated, ['meta' => '85'], 'Ana alterou o SLA: meta de 85%'],
        ];
    }

    /** @param  array<string, mixed>  $detail */
    #[DataProvider('frases')]
    public function test_frase_da_auditoria(AuditAction $acao, array $detail, string $esperado): void
    {
        $log = new AuditLog(['action' => $acao->value, 'actor_label' => 'Ana', 'subject' => 'Beto', 'detail' => $detail]);

        $this->assertSame($esperado, AuditLogText::sentence($log));
    }
}
