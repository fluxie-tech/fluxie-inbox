<?php

namespace Tests\Feature\Audit;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Support\AuditLogText;
use Tests\TestCase;

class AuditActionTest extends TestCase
{
    public function test_todo_caso_tem_rotulo_e_grupo_conhecido(): void
    {
        $this->assertCount(31, AuditAction::cases());
        $this->assertSame(['Acesso', 'Usuários', 'Backup', 'Configurações', 'Segurança'], AuditAction::groups());

        foreach (AuditAction::cases() as $action) {
            $this->assertNotSame('', $action->label(), $action->value);
            $this->assertContains($action->group(), AuditAction::groups(), $action->value);
        }
    }

    public function test_valores_gravados_e_grupos(): void
    {
        $this->assertSame('auth.login_failed', AuditAction::LoginFailed->value);
        $this->assertSame('Acesso', AuditAction::Logout->group());
        $this->assertSame('Usuários', AuditAction::UserRoleChanged->group());
        $this->assertSame('Backup', AuditAction::RestoreFailed->group());
        $this->assertSame('Configurações', AuditAction::RetentionPurgeRequested->group());
        $this->assertSame('Segurança', AuditAction::CspViolation->group());
        $this->assertSame('Violação da CSP', AuditAction::CspViolation->label());
        $this->assertSame('Configurações', AuditAction::SlaUpdated->group());
        $this->assertSame('SLA alterado', AuditAction::SlaUpdated->label());
    }

    public function test_toda_acao_vira_detalhe_em_portugues_sem_json_nem_segredo(): void
    {
        foreach (AuditAction::cases() as $action) {
            $log = new AuditLog([
                'action' => $action->value,
                'actor_label' => 'Ana Souza <ana@fluxie.test>',
                'subject' => 'Alvo',
                'detail' => ['role' => 'atendente', 'from' => 'atendente', 'to' => 'supervisor', 'fields' => ['name', 'sectors'], 'minutos' => 15, 'mode' => 'restore', 'message' => 'Concluída.', 'password' => 'senha-secreta-123', 'token' => 'tok-secreto'],
            ]);

            $sentence = AuditLogText::detail($log);

            $this->assertNotSame('', $sentence, $action->value);
            $this->assertNotSame($action->value, $sentence, 'Ação nova sem frase em AuditLogText.');
            $this->assertStringNotContainsString('{', $sentence, $action->value);
            $this->assertStringNotContainsString('senha-secreta-123', $sentence, $action->value);
            $this->assertStringNotContainsString('tok-secreto', $sentence, $action->value);
        }
    }

    public function test_detalhes_conhecidos_sem_repetir_quem_nem_a_acao(): void
    {
        $text = fn (AuditAction $a, ?string $subject, array $detail = [], ?string $actor = 'Ana Souza <ana@fluxie.test>'): string => AuditLogText::detail(new AuditLog(['action' => $a->value, 'actor_label' => $actor, 'subject' => $subject, 'detail' => $detail]));

        $this->assertSame('', $text(AuditAction::Login, null));
        $this->assertSame('ana@fluxie.test', $text(AuditAction::LoginFailed, 'ana@fluxie.test', [], null));
        $this->assertSame('Beto: '.UserRole::ATENDENTE->label().' → '.UserRole::SUPERVISOR->label(), $text(AuditAction::UserRoleChanged, 'Beto', ['from' => 'atendente', 'to' => 'supervisor']));
        $this->assertSame('Beto (nome, setores)', $text(AuditAction::UserUpdated, 'Beto', ['fields' => ['name', 'sectors']]));
        $this->assertSame('Beto ('.UserRole::ATENDENTE->label().')', $text(AuditAction::UserCreated, 'Beto', ['role' => 'atendente']));
        $this->assertSame('15 min, meta de 85%', $text(AuditAction::SlaUpdated, null, ['minutos' => 15, 'meta' => 85]));
        $this->assertSame('', $text(AuditAction::SlaUpdated, null));
        $this->assertSame('Marina Costa', $text(AuditAction::AccessContactUpdated, 'Marina Costa'));
        $this->assertSame('Roxo', $text(AuditAction::AccentPaletteUpdated, 'Roxo'));
        $this->assertSame('https://evil.test/x.js (script-src-elem) em https://app.test/inbox', $text(AuditAction::CspViolation, 'script-src-elem', ['blocked' => 'https://evil.test/x.js', 'document' => 'https://app.test/inbox'], 'Navegador'));
    }

    public function test_acao_desconhecida_nao_mostra_o_detalhe_bruto(): void
    {
        $this->assertSame('', AuditLogText::detail(new AuditLog(['action' => 'algo.novo', 'detail' => ['x' => 1]])));
    }
}
