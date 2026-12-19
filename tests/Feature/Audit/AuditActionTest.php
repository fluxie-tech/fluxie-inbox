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

    public function test_toda_acao_vira_frase_em_portugues_sem_json_nem_segredo(): void
    {
        foreach (AuditAction::cases() as $action) {
            $log = new AuditLog([
                'action' => $action->value,
                'actor_label' => 'Ana Souza <ana@fluxie.test>',
                'subject' => 'Alvo',
                'detail' => ['role' => 'atendente', 'from' => 'atendente', 'to' => 'supervisor', 'fields' => ['name', 'sectors'], 'mode' => 'restore', 'message' => 'Concluída.', 'password' => 'senha-secreta-123', 'token' => 'tok-secreto'],
            ]);

            $sentence = AuditLogText::sentence($log);

            $this->assertNotSame('', $sentence, $action->value);
            $this->assertNotSame($action->value, $sentence, 'Ação nova sem frase em AuditLogText.');
            $this->assertStringNotContainsString('{', $sentence, $action->value);
            $this->assertStringNotContainsString('senha-secreta-123', $sentence, $action->value);
            $this->assertStringNotContainsString('tok-secreto', $sentence, $action->value);
        }
    }

    public function test_frases_conhecidas(): void
    {
        $text = fn (AuditAction $a, ?string $subject, array $detail = [], ?string $actor = 'Ana Souza <ana@fluxie.test>'): string => AuditLogText::sentence(new AuditLog(['action' => $a->value, 'actor_label' => $actor, 'subject' => $subject, 'detail' => $detail]));

        $this->assertSame('Ana Souza <ana@fluxie.test> entrou no sistema', $text(AuditAction::Login, null));
        $this->assertSame('Login recusado para ana@fluxie.test', $text(AuditAction::LoginFailed, 'ana@fluxie.test', [], null));
        $this->assertSame('Ana Souza <ana@fluxie.test> mudou o papel de Beto: '.UserRole::ATENDENTE->label().' → '.UserRole::SUPERVISOR->label(), $text(AuditAction::UserRoleChanged, 'Beto', ['from' => 'atendente', 'to' => 'supervisor']));
        $this->assertSame('Ana Souza <ana@fluxie.test> alterou o usuário Beto (nome, setores)', $text(AuditAction::UserUpdated, 'Beto', ['fields' => ['name', 'sectors']]));
        $this->assertSame('Ana Souza <ana@fluxie.test> criou o usuário Beto ('.UserRole::ATENDENTE->label().')', $text(AuditAction::UserCreated, 'Beto', ['role' => 'atendente']));
        $this->assertSame('Ana Souza <ana@fluxie.test> alterou o SLA: 15 min, meta de 85%', $text(AuditAction::SlaUpdated, null, ['minutos' => 15, 'meta' => 85]));
        $this->assertSame('Ana Souza <ana@fluxie.test> alterou o SLA', $text(AuditAction::SlaUpdated, null));
        $this->assertSame('Ana Souza <ana@fluxie.test> alterou o contato para acesso: Marina Costa', $text(AuditAction::AccessContactUpdated, 'Marina Costa'));
        $this->assertSame('Ana Souza <ana@fluxie.test> trocou a cor do sistema para Roxo', $text(AuditAction::AccentPaletteUpdated, 'Roxo'));
        $this->assertSame('Navegador bloqueou https://evil.test/x.js (script-src-elem) em https://app.test/inbox', $text(AuditAction::CspViolation, 'script-src-elem', ['blocked' => 'https://evil.test/x.js', 'document' => 'https://app.test/inbox'], 'Navegador'));
    }

    public function test_acao_desconhecida_aparece_pelo_proprio_nome(): void
    {
        $this->assertSame('algo.novo', AuditLogText::sentence(new AuditLog(['action' => 'algo.novo', 'detail' => ['x' => 1]])));
    }
}
