<?php

namespace Tests\Feature\Layout;

use App\Http\Middleware\RememberSettingsPage;
use App\Support\Navigation;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/** Só a tela do menu de Configuração aberta com GET e sucesso vira a "última tela": nem download, nem envio de formulário, nem erro. */
class RememberSettingsPageTest extends TestCase
{
    /** @return array<string, array{string, string, int, ?string}> */
    public static function pedidos(): array
    {
        return [
            'tela do menu aberta' => ['GET', 'configuracoes.etiquetas', 200, 'configuracoes.etiquetas'],
            'download de backup (não é tela do menu)' => ['GET', 'configuracoes.backups.baixar', 200, null],
            'envio de formulário' => ['POST', 'configuracoes.etiquetas', 200, null],
            'tela que falhou' => ['GET', 'configuracoes.etiquetas', 403, null],
            'tela de fora da Configuração' => ['GET', 'team', 200, null],
        ];
    }

    #[DataProvider('pedidos')]
    public function test_guarda_so_a_tela_do_menu_aberta_com_sucesso(string $method, string $name, int $status, ?string $remembered): void
    {
        $request = Request::create('/x', $method);
        $request->setLaravelSession($this->app['session.store']);
        $route = (new Route($method, '/x', []))->name($name);
        $request->setRouteResolver(fn () => $route);

        (new RememberSettingsPage)->handle($request, fn () => new Response('ok', $status));

        $this->assertSame($remembered, session(Navigation::SETTINGS_MEMORY_KEY));
    }
}
