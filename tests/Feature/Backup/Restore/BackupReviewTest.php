<?php

namespace Tests\Feature\Backup\Restore;

use App\Services\Backup\Restore\AdminDatabase;
use App\Services\Backup\Restore\BackupReview;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class BackupReviewTest extends TestCase
{
    public function test_banco_de_administracao_inacessivel_deixa_a_lista_de_guardados_vazia(): void
    {
        $this->mock(AdminDatabase::class, fn (MockInterface $mock) => $mock->shouldReceive('stored')->andThrow(new RuntimeException('sem conexão')));

        $review = app(BackupReview::class);

        $this->assertSame([], $review->stored());
        $this->assertNull($review->reviewStored('qualquer'));
    }
}
