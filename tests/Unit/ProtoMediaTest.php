<?php

namespace Tests\Unit;

use App\Services\Inbox\ProtoMedia;
use PHPUnit\Framework\TestCase;

use function sys_get_temp_dir;
use function uniqid;

class ProtoMediaTest extends TestCase
{
    public function test_dimensions_le_camel_e_pascal_case_e_descarta_lado_invalido(): void
    {
        $this->assertSame([640, 480], ProtoMedia::dimensions(['imageMessage' => ['width' => 640, 'height' => 480]]));
        $this->assertSame([320, 240], ProtoMedia::dimensions(['VideoMessage' => ['Width' => 320, 'Height' => 240]]));
        $this->assertSame([null, null], ProtoMedia::dimensions(['stickerMessage' => ['width' => 0, 'height' => 512]]));
        $this->assertSame([null, null], ProtoMedia::dimensions('x'));
        $this->assertSame([null, null], ProtoMedia::dimensions([]));
    }

    public function test_video_inexistente_fica_sem_medida(): void
    {
        $this->assertSame([null, null], ProtoMedia::videoFile(sys_get_temp_dir().'/nao-existe-'.uniqid().'.mp4'));
    }
}
