<?php

namespace Tests\Feature\Audit;

use App\Enums\UserRole;
use App\Livewire\Audit\SystemLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class SystemLogBadgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_rotulo_longo_da_acao_do_sistema_quebra_dentro_da_coluna(): void
    {
        // 'Volta ao banco guardado pedida' é um rótulo longo de AuditAction (não cabe em w-56 numa linha).
        DB::table('audit_logs')->insert([
            'action' => 'restore.switched', 'subject' => null, 'actor_label' => 'Ana Souza <ana@fluxie.test>', 'actor_user_id' => null,
            'ip' => '10.0.0.9', 'detail' => null, 'created_at' => now(),
        ]);

        $html = Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(SystemLog::class)->html();

        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);

        $selo = $xpath->query("//span[@data-status-tone][contains(normalize-space(.), 'Volta ao banco guardado pedida')]")->item(0);
        $this->assertInstanceOf(\DOMElement::class, $selo, 'selo do rótulo longo não renderizado');
        $this->assertStringContainsString('whitespace-normal', $selo->getAttribute('class'));
        $this->assertStringContainsString('rounded-md', $selo->getAttribute('class'));
        $this->assertStringNotContainsString('whitespace-nowrap', $selo->getAttribute('class'));

        $celula = $xpath->query('ancestor::td[1]', $selo)->item(0);
        $this->assertInstanceOf(\DOMElement::class, $celula);
        $this->assertStringContainsString('whitespace-normal', $celula->getAttribute('class'));
    }
}
