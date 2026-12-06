<?php

namespace Tests\Feature\Livewire;

use App\Enums\UserRole;
use App\Livewire\Inbox\NewConversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Nova conversa e a busca Ctrl+K não pesam na carga da página: entram logo depois dela. */
class DeferredWindowsTest extends TestCase
{
    use RefreshDatabase;

    public function test_nova_conversa_e_busca_nao_renderizam_na_carga_da_pagina(): void
    {
        $html = $this->actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->get('/inbox')->assertOk()->getContent();

        $this->assertStringNotContainsString('O ticket nasce com a primeira mensagem', $html);
        $this->assertStringNotContainsString('id="palette-input"', $html);
        $this->assertStringContainsString('"name":"inbox.new-conversation"', str_replace('&quot;', '"', $html));
        $this->assertMatchesRegularExpression('/<div(?=[^>]*class="absolute")(?=[^>]*data-new-conversation-pending)[^>]*><\/div>/', $html);
        $this->assertStringContainsString('"name":"search.palette"', str_replace('&quot;', '"', $html));
    }

    public function test_a_janela_carregada_reexecuta_o_pedido_de_abrir_guardado(): void
    {
        Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(NewConversation::class)
            ->assertSeeHtml('x-data="newConversationReplay($wire)"');
    }
}
