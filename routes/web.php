<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AvatarController;
use App\Http\Controllers\BackupDownloadController;
use App\Http\Controllers\BroadcastAuthController;
use App\Http\Controllers\CspReportController;
use App\Http\Controllers\GoogleConnectionController;
use App\Http\Controllers\LogoController;
use App\Http\Controllers\MessageMediaController;
use App\Http\Controllers\RestorePageController;
use App\Http\Controllers\RestoreStatusController;
use App\Http\Controllers\Webhooks\WahaWebhookController;
use App\Http\Middleware\RedirectToSetup;
use App\Http\Middleware\RememberSettingsPage;
use App\Livewire\Audit\Index as AuditIndex;
use App\Livewire\Audit\SystemLog as AuditSystemLog;
use App\Livewire\Automation\Editor as AutomationEditor;
use App\Livewire\Automation\Index as AutomationIndex;
use App\Livewire\Contacts\Index as ContactsIndex;
use App\Livewire\History\Index as HistoryIndex;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Reports\Index as ReportsIndex;
use App\Livewire\Settings\AutoClose;
use App\Livewire\Settings\Backups;
use App\Livewire\Settings\BusinessHoursPage;
use App\Livewire\Settings\Channels;
use App\Livewire\Settings\Closing;
use App\Livewire\Settings\Company;
use App\Livewire\Settings\GoogleContacts;
use App\Livewire\Settings\Holidays;
use App\Livewire\Settings\QuickReplies;
use App\Livewire\Settings\Retention;
use App\Livewire\Settings\Sectors;
use App\Livewire\Settings\System;
use App\Livewire\Settings\Tags;
use App\Livewire\Settings\Users;
use App\Livewire\Setup\FirstSteps;
use App\Livewire\Setup\Install;
use App\Livewire\Team\Index as TeamIndex;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::redirect('/', '/inbox')->name('home');

Route::get('instalar', Install::class)->name('instalar');
Route::get('primeiros-passos', FirstSteps::class)->middleware(['auth', 'can:admin'])->name('primeiros-passos');

// O WAHA não guarda cookie: com sessão, cada evento criaria uma sessão órfã no Redis. HMAC e limite não dependem dela.
Route::post('webhooks/waha', WahaWebhookController::class)->middleware('throttle:webhook')
    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, AddQueuedCookiesToResponse::class, EncryptCookies::class, PreventRequestForgery::class])
    ->name('webhooks.waha');
// Coletor das violações da CSP: o navegador envia sem cookie e fora de qualquer tela, então não abre sessão nem passa pelo assistente.
Route::post('csp-report', CspReportController::class)->middleware('throttle:csp-report')
    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, AddQueuedCookiesToResponse::class, EncryptCookies::class, PreventRequestForgery::class, RedirectToSetup::class])
    ->name('csp-report');
Route::get('marca/logo', LogoController::class)->name('logo');
// Sem `auth` nem CSRF, como o `/broadcasting/auth` do Laravel: quem nega é cada canal, e a resposta só serve a quem a lê na mesma origem.
Route::post('broadcasting/auth-lote', BroadcastAuthController::class)->withoutMiddleware(PreventRequestForgery::class);

// Fora de `auth` e da manutenção de propósito: o admin acompanha a restauração mesmo com o sistema em manutenção.
Route::get('restauracao', RestorePageController::class)->name('restauracao');
Route::get('restauracao/estado', RestoreStatusController::class)->name('restauracao.estado');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('inbox', Inbox::class)->name('inbox');
    Route::get('contatos', ContactsIndex::class)->name('contatos');
    Route::get('historico', HistoryIndex::class)->name('historico');
    Route::post('atividade', ActivityController::class)->middleware('throttle:activity')->name('atividade');
    Route::get('midia/{message}', MessageMediaController::class)->name('midia');
    Route::get('avatares/{type}/{id}', AvatarController::class)->whereIn('type', ['users', 'contacts'])->whereNumber('id')->name('avatar');
});

Route::middleware(['auth', 'can:supervisor', RememberSettingsPage::class])->group(function () {
    Route::get('equipe', TeamIndex::class)->name('team');
    Route::get('relatorios', ReportsIndex::class)->name('relatorios');
    Route::get('configuracoes/usuarios', Users::class)->name('configuracoes.usuarios');
    Route::get('configuracoes/respostas-rapidas', QuickReplies::class)->name('configuracoes.respostas');
    Route::get('configuracoes/etiquetas', Tags::class)->name('configuracoes.etiquetas');
    Route::get('automacao', AutomationIndex::class)->name('automacao');
    Route::get('automacao/{workflow}', AutomationEditor::class)->name('automacao.editar');
    Route::get('auditoria', AuditIndex::class)->name('auditoria');
});

Route::middleware(['auth', 'can:admin', RememberSettingsPage::class])->group(function () {
    Route::get('auditoria/sistema', AuditSystemLog::class)->name('auditoria.sistema');
    Route::get('configuracoes/canais', Channels::class)->name('configuracoes.canais');
    Route::get('configuracoes/horario', BusinessHoursPage::class)->name('configuracoes.horario');
    Route::get('configuracoes/feriados', Holidays::class)->name('configuracoes.feriados');
    Route::get('configuracoes/empresa', Company::class)->name('configuracoes.empresa');
    Route::get('configuracoes/google', GoogleContacts::class)->name('configuracoes.google');
    Route::get('configuracoes/google/redirect', [GoogleConnectionController::class, 'redirect'])->name('configuracoes.google.redirect');
    Route::get('configuracoes/google/callback', [GoogleConnectionController::class, 'callback'])->name('configuracoes.google.callback');
    Route::get('configuracoes/retencao', Retention::class)->name('configuracoes.retencao');
    Route::get('configuracoes/sistema', System::class)->name('configuracoes.sistema');
    Route::get('configuracoes/backups', Backups::class)->name('configuracoes.backups');
    Route::get('configuracoes/backups/{name}', BackupDownloadController::class)->where('name', '[A-Za-z0-9._-]+')->name('configuracoes.backups.baixar');
    Route::get('configuracoes/setores', Sectors::class)->name('configuracoes.setores');
    Route::get('configuracoes/motivos-de-encerramento', Closing::class)->name('configuracoes.motivos');
    Route::get('configuracoes/encerramento-automatico', AutoClose::class)->name('configuracoes.encerramento-automatico');
    Route::redirect('configuracoes/encerramento', '/configuracoes/motivos-de-encerramento', 301);
});

require __DIR__.'/settings.php';
