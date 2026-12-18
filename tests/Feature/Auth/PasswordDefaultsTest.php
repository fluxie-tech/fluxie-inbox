<?php

namespace Tests\Feature\Auth;

use App\Actions\Users\SaveUser;
use App\Support\PasswordRequirements;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_keys;
use function file_get_contents;
use function in_array;
use function json_decode;
use function json_encode;

/** A regra de senha padrão (usuários, Minha conta, redefinição) nunca consulta serviço de terceiros. */
class PasswordDefaultsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app->detectEnvironment(fn (): string => 'production');
        Http::fake();
    }

    public function test_em_producao_valida_sem_consultar_servico_externo(): void
    {
        $this->assertTrue(Validator::make(['password' => 'Senha-forte-123!'], ['password' => Password::default()])->passes());
        // A checagem de vazamento falha aberta (erro de rede vira "passa"): só a ausência de pedido prova que não há consulta.
        Http::assertNothingSent();
    }

    public function test_em_producao_continua_exigindo_maiuscula_numero_e_simbolo(): void
    {
        $this->assertTrue(Validator::make(['password' => 'senhasimples'], ['password' => Password::default()])->fails());
    }

    public function test_o_formulario_de_usuarios_cita_o_minimo_de_producao(): void
    {
        $erro = Validator::make(['password' => 'Ab1!efgh'], ['password' => SaveUser::rules(null)['password']], SaveUser::MESSAGES)->errors()->first('password');

        $this->assertStringContainsString('12', $erro);
    }

    /** @return array<string, array{string, array<string, int|true>}> */
    public static function requisitosPorAmbiente(): array
    {
        return [
            'produção' => ['production', ['min' => 12, 'mixedCase' => true, 'letters' => true, 'numbers' => true, 'symbols' => true]],
            'fora da produção' => ['local', ['min' => 8]],
        ];
    }

    /** @param array<string, int|true> $esperado */
    #[DataProvider('requisitosPorAmbiente')]
    public function test_expoe_os_requisitos_ligados_em_cada_ambiente(string $ambiente, array $esperado): void
    {
        $this->app->detectEnvironment(fn (): string => $ambiente);

        $this->assertSame($esperado, PasswordRequirements::current());
    }

    /** @return array<string, array{Closure(Password): Password}> */
    public static function regrasQueATelaNaoMostra(): array
    {
        return [
            'tamanho máximo' => [fn (Password $regra): Password => $regra->max(64)],
            'senha vazada' => [fn (Password $regra): Password => $regra->uncompromised()],
            'regra própria' => [fn (Password $regra): Password => $regra->rules(['not_in:123'])],
        ];
    }

    /** @param Closure(Password): Password $liga */
    #[DataProvider('regrasQueATelaNaoMostra')]
    public function test_recusa_expor_requisitos_que_a_tela_nao_sabe_mostrar(Closure $liga): void
    {
        Password::defaults(fn (): Password => $liga(Password::min(8)));

        $this->expectException(LogicException::class);

        PasswordRequirements::current();
    }

    /** @return array<int|string, array<int, mixed>> */
    public static function amostrasDeSenha(): array
    {
        $casos = [];

        $amostras = Arr::array(['lista' => json_decode((string) file_get_contents(__DIR__.'/../../js/fixtures/password-samples.json'), true)], 'lista');

        foreach (array_keys($amostras) as $i) {
            $senha = Arr::string($amostras, "{$i}.password");
            $casos[(string) json_encode($senha, JSON_UNESCAPED_UNICODE)] = [$senha, Arr::array($amostras, "{$i}.met")];
        }

        return $casos;
    }

    /** @param list<string> $atendidos */
    #[DataProvider('amostrasDeSenha')]
    public function test_o_validador_concorda_com_a_fixture_em_cada_requisito(string $senha, array $atendidos): void
    {
        $regras = [
            'min' => Password::min(8),
            'mixedCase' => Password::min(1)->mixedCase(),
            'letters' => Password::min(1)->letters(),
            'numbers' => Password::min(1)->numbers(),
            'symbols' => Password::min(1)->symbols(),
        ];

        foreach ($regras as $requisito => $regra) {
            // O validador do Laravel ignora string vazia (a regra nem roda): vazio não atende requisito nenhum, como na tela.
            $passa = $senha !== '' && Validator::make(['password' => $senha], ['password' => ['sometimes', $regra]])->passes();

            $this->assertSame(in_array($requisito, $atendidos, true), $passa, "{$requisito} para ".json_encode($senha, JSON_UNESCAPED_UNICODE));
        }
    }
}
