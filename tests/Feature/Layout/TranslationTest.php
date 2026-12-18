<?php

namespace Tests\Feature\Layout;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

use function array_diff;
use function array_filter;
use function array_unique;
use function array_values;
use function bin2hex;
use function file_get_contents;
use function in_array;
use function is_array;
use function json_decode;
use function preg_match;
use function preg_match_all;
use function random_bytes;
use function str_ends_with;

class TranslationTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<string> */
    private function usedKeys(): array
    {
        $keys = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('app')));
        $views = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views')));

        foreach ([$files, $views] as $iterator) {
            foreach ($iterator as $file) {
                if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.php')) {
                    continue;
                }

                preg_match_all('/__[(]\s*([\'"])(.*?)\1/s', (string) file_get_contents($file->getPathname()), $found);
                $keys = [...$keys, ...$found[2]];
            }
        }

        // Chaves de grupo (`auth.failed`) vivem nos arquivos PHP de idioma, não no JSON.
        return array_values(array_unique(array_filter($keys, fn (string $key): bool => preg_match('/^[a-z_]+[.][a-z_.]+$/', $key) !== 1)));
    }

    public function test_toda_chave_usada_em_codigo_tem_traducao(): void
    {
        $json = json_decode((string) file_get_contents(base_path('lang/pt_BR.json')), true, 512, JSON_THROW_ON_ERROR);

        $this->assertNotEmpty($this->usedKeys());
        $this->assertSame([], array_values(array_filter($this->usedKeys(), fn (string $key): bool => ! isset($json[$key]))));
    }

    /** @return array<string, array{string}> */
    public static function rotulosDoFlux(): array
    {
        // Nomes acessíveis que o Flux escreve em inglês no X do modal, no campo com "clearable", no olho da senha e no OTP.
        return [
            'X do modal' => ['Close modal'],
            'limpar campo' => ['Clear input'],
            'ver senha' => ['Toggle password visibility'],
            'caractere do código' => ['Character {current} of {total}'],
        ];
    }

    #[DataProvider('rotulosDoFlux')]
    public function test_rotulo_acessivel_do_flux_esta_em_portugues(string $key): void
    {
        $this->assertNotSame($key, __($key));
    }

    public function test_login_com_senha_errada_responde_em_portugues(): void
    {
        // E-mail novo a cada execução: o teto por hora do login guarda a contagem no cache (Redis persistente no desenvolvimento).
        $email = 'ana-'.bin2hex(random_bytes(6)).'@example.com';
        User::factory()->create(['email' => $email]);

        $response = $this->from('/login')->post('/login', ['email' => $email, 'password' => 'senha-errada']);

        $response->assertSessionHasErrors('email');
        $message = (string) session('errors')->first('email');
        $this->assertStringNotContainsString('credentials', $message);
        $this->assertSame(trans('auth.failed'), $message);
        $this->assertStringNotContainsString('These credentials', $message);
    }

    public function test_validacao_em_portugues(): void
    {
        $this->from('/login')->post('/login', [])->assertSessionHasErrors(['email' => trans('validation.required', ['attribute' => trans('validation.attributes.email')])]);
        $this->assertStringNotContainsString('field is required', (string) session('errors')->first('email'));
    }

    public function test_telas_publicas_sem_ingles(): void
    {
        foreach (['/login'] as $url) {
            $html = (string) $this->get($url)->assertOk()->getContent();

            foreach (['Forgot password', 'Email address', 'Log in', 'Reset password', 'Remember me', 'Email password reset link', 'Or, return to'] as $english) {
                $this->assertStringNotContainsString($english, $html, $url.': '.$english);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $lines
     * @return list<string>
     */
    private function flatKeys(array $lines, string $prefix = ''): array
    {
        $keys = [];

        foreach ($lines as $key => $value) {
            if ($prefix === '' && in_array($key, ['attributes', 'custom'], true)) {
                continue;
            }

            $keys = [...$keys, ...(is_array($value) ? $this->flatKeys($value, $prefix.$key.'.') : [$prefix.$key])];
        }

        return $keys;
    }

    public function test_validation_cobre_todas_as_chaves_do_framework(): void
    {
        $framework = $this->flatKeys(require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php'));
        $ptBr = $this->flatKeys(require lang_path('pt_BR/validation.php'));

        $this->assertNotEmpty($framework);
        $this->assertSame([], array_values(array_diff($framework, $ptBr)));
    }
}
