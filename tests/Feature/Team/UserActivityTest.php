<?php

namespace Tests\Feature\Team;

use App\Models\User;
use App\Services\Team\UserActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_keys;

class UserActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_o_sinal_grava_o_uso_e_dez_minutos_sem_sinal_deixam_a_pessoa_sem_uso(): void
    {
        $user = User::factory()->create();
        $activity = app(UserActivity::class);

        $this->actingAs($user)->postJson(route('atividade'))->assertNoContent();

        $this->assertFalse(UserActivity::isAway($activity->lastUse($user)));

        $this->travel(UserActivity::AWAY_AFTER_MINUTES - 1)->minutes();
        $this->assertFalse(UserActivity::isAway($activity->lastUse($user)));

        $this->travel(2)->minutes();
        $this->assertTrue(UserActivity::isAway($activity->lastUse($user)));

        $this->actingAs($user)->postJson(route('atividade'))->assertNoContent();
        $this->assertFalse(UserActivity::isAway($activity->lastUse($user)));
    }

    public function test_entrar_conta_como_uso_sem_esperar_o_primeiro_gesto(): void
    {
        $user = User::factory()->create();
        $activity = app(UserActivity::class);
        $this->assertNull($activity->lastUse($user));

        Auth::login($user);

        $this->assertNotNull($activity->lastUse($user));
        $this->assertFalse(UserActivity::isAway($activity->lastUse($user)));
    }

    public function test_sem_sinal_a_pessoa_e_desconhecida_e_nao_conta_como_sem_uso(): void
    {
        $user = User::factory()->create();
        $activity = app(UserActivity::class);

        $this->assertNull($activity->lastUse($user));
        $this->assertFalse(UserActivity::isAway($activity->lastUse($user)));
    }

    public function test_leitura_de_varias_pessoas_devolve_cada_uma_com_o_seu_ultimo_uso(): void
    {
        [$a, $b, $c] = User::factory()->count(3)->create()->all();
        $activity = app(UserActivity::class);

        $activity->touch($a);
        $this->travel(5)->minutes();
        $activity->touch($b);

        $uses = $activity->lastUseMany([$a, $b, $c]);

        $this->assertSame([$a->id, $b->id, $c->id], array_keys($uses));
        $this->assertTrue($uses[$a->id]->lt($uses[$b->id]));
        $this->assertNull($uses[$c->id]);
    }

    /** O Redis devolve o número como texto; o driver `array` dos testes devolve inteiro. */
    #[DataProvider('formasDoValorNoCache')]
    public function test_le_o_ultimo_uso_como_o_cache_o_devolve(callable $forma): void
    {
        $user = User::factory()->create();
        $moment = now()->subMinutes(3)->startOfSecond();
        Cache::put('user-activity:'.$user->id, $forma($moment->getTimestamp()), now()->addHour());

        $this->assertSame($moment->getTimestamp(), app(UserActivity::class)->lastUse($user)?->getTimestamp());
    }

    /** @return array<string, array{callable}> */
    public static function formasDoValorNoCache(): array
    {
        return [
            'inteiro (array, file)' => [fn (int $at): int => $at],
            'texto (Redis)' => [fn (int $at): string => (string) $at],
        ];
    }

    public function test_sinal_de_quem_nao_pode_usar_o_app_e_recusado_e_nao_grava(): void
    {
        $inactive = User::factory()->create(['active' => false]);

        $this->postJson(route('atividade'))->assertUnauthorized();
        $this->actingAs($inactive)->postJson(route('atividade'))->assertUnauthorized();

        $this->assertNull(app(UserActivity::class)->lastUse($inactive));
    }

    public function test_acima_do_limite_por_minuto_o_sinal_e_recusado(): void
    {
        config(['security.activity_per_minute' => 2]);
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('atividade'))->assertNoContent();
        $this->actingAs($user)->postJson(route('atividade'))->assertNoContent();
        $this->actingAs($user)->postJson(route('atividade'))->assertTooManyRequests();
    }
}
