<?php

namespace Tests\Feature\Inbox;

use App\Services\Inbox\LastInboundMark;
use Carbon\Carbon;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/** A marca da última mensagem do cliente por ticket: sobe sozinha, vale um dia e nunca derruba a ingestão. */
class LastInboundMarkTest extends TestCase
{
    use RefreshDatabase;

    private const START = '2026-12-01 12:00:00';

    protected function setUp(): void
    {
        parent::setUp();

        // No CI o cache é o Redis; o relógio simulado só vale para o cache em memória.
        config(['cache.default' => 'array']);
        Cache::flush();
        Carbon::setTestNow(self::START);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_a_marca_so_sobe(): void
    {
        LastInboundMark::note(7, 10);
        LastInboundMark::note(7, 5);

        $this->assertSame(10, Cache::get('presence-last-in:7'));

        LastInboundMark::note(7, 11);

        $this->assertSame(11, Cache::get('presence-last-in:7'));
    }

    public function test_a_marca_vale_um_dia_e_repetir_o_mesmo_id_nao_a_renova(): void
    {
        LastInboundMark::note(7, 10);
        Carbon::setTestNow(Carbon::parse(self::START)->addHours(12));
        LastInboundMark::note(7, 10);

        Carbon::setTestNow(Carbon::parse(self::START)->addHours(23));
        $this->assertSame(10, Cache::get('presence-last-in:7'));

        Carbon::setTestNow(Carbon::parse(self::START)->addHours(25));
        $this->assertNull(Cache::get('presence-last-in:7'));
    }

    public function test_quem_espera_a_trava_de_outro_desiste_depois_de_quase_dois_segundos_e_a_marca_antiga_sai(): void
    {
        Sleep::fake(syncWithCarbon: true);
        Cache::put('presence-last-in:7', 3, now()->addDay());
        $other = Cache::lock('presence-last-in-lock:7', 60);
        $this->assertTrue($other->get());
        $start = now();

        LastInboundMark::note(7, 10);

        // O Laravel desiste quando o próximo cochilo de 250 ms passaria dos 2 s de espera.
        $this->assertSame(1750, (int) $start->diffInMilliseconds(now()));
        $this->assertNull(Cache::get('presence-last-in:7'));
    }

    /** @return array<string, array{int, bool}> */
    public static function momentosDaTrava(): array
    {
        return [
            'aos 4,5 s a trava ainda é de quem grava' => [4500, false],
            'aos 5,5 s a trava já expirou' => [5500, true],
        ];
    }

    #[DataProvider('momentosDaTrava')]
    public function test_a_trava_de_quem_grava_vale_cinco_segundos(int $millisecondsLater, bool $free): void
    {
        $probe = null;
        Event::listen(KeyWritten::class, function (KeyWritten $event) use ($millisecondsLater, &$probe): void {
            if ($event->key !== 'presence-last-in:7') {
                return;
            }

            Carbon::setTestNow(Carbon::parse(self::START)->addMilliseconds($millisecondsLater));
            $probe = Cache::lock('presence-last-in-lock:7', 1)->get();
        });

        LastInboundMark::note(7, 10);

        $this->assertSame($free, $probe);
    }

    public function test_cache_fora_do_ar_na_gravacao_registra_o_erro_e_apaga_a_marca(): void
    {
        Log::spy();
        Cache::shouldReceive('lock')->once()->andThrow(new RuntimeException('cache fora'));
        Cache::shouldReceive('forget')->once()->with('presence-last-in:7');

        LastInboundMark::note(7, 10);

        Log::shouldHaveReceived('warning')->once()->with(Mockery::type('string'), ['erro' => 'cache fora']);
    }

    public function test_cache_fora_do_ar_ao_esquecer_registra_o_erro(): void
    {
        Log::spy();
        Cache::shouldReceive('forget')->once()->andThrow(new RuntimeException('cache fora'));

        LastInboundMark::forget(7);

        Log::shouldHaveReceived('warning')->once()->with(Mockery::type('string'), ['erro' => 'cache fora']);
    }

    /** @return array<string, array{mixed, int, bool}> */
    public static function marcasEVistos(): array
    {
        return [
            'marca no visto: nem consulta' => [10, 10, true],
            'marca abaixo do visto: nem consulta' => [9, 10, true],
            'marca acima do visto: consulta' => [11, 10, false],
            'sem marca: consulta' => [null, 10, false],
            'marca que não é número: consulta' => ['x', 10, false],
        ];
    }

    #[DataProvider('marcasEVistos')]
    public function test_so_consulta_o_banco_quando_a_marca_passa_do_visto(mixed $mark, int $seenUpTo, bool $skipsQuery): void
    {
        if ($mark !== null) {
            Cache::put('presence-last-in:7', $mark, now()->addDay());
        }

        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        $this->assertCount(0, LastInboundMark::newerThan(7, $seenUpTo, 5));
        $this->assertSame($skipsQuery ? 0 : 1, $queries);
    }
}
