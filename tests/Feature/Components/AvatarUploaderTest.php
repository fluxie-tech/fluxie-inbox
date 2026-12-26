<?php

namespace Tests\Feature\Components;

use App\Livewire\Concerns\ReceivesAvatar;
use App\Services\Media\AvatarImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Component;
use Livewire\Livewire;
use Tests\TestCase;

use function getimagesizefromstring;
use function str_repeat;

/** Componente só de teste: expõe o que a trait entrega. */
class AvatarReceiver extends Component
{
    use ReceivesAvatar;

    public int $side = 0;

    public function process(): void
    {
        $info = getimagesizefromstring($this->avatarWebp(AvatarImage::SIZE_PERSON));
        $this->side = $info[0];
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

class AvatarUploaderTest extends TestCase
{
    use RefreshDatabase;

    public function test_botao_de_escolher_a_imagem_diz_trocar_foto_para_pessoa_e_escolher_imagem_para_logo(): void
    {
        $this->blade('<x-avatar-uploader model="photo" name="Maria Souza" shape="round" />')
            ->assertSee(['Trocar foto', 'Aproximar', 'Afastar', 'Mover para a esquerda', 'Usar esta foto', 'Cancelar'])
            ->assertDontSee('Escolher imagem');
        $this->blade('<x-avatar-uploader model="photo" name="Empresa" shape="rounded" />')
            ->assertSee('Escolher imagem')
            ->assertDontSee('Trocar foto');
    }

    public function test_uploader_mostra_a_foto_atual_ou_o_monograma(): void
    {
        $this->blade('<x-avatar-uploader model="photo" name="Maria Souza" current="/avatares/users/1" />')->assertSee('/avatares/users/1', false);
        $this->blade('<x-avatar-uploader model="photo" name="Maria Souza" />')->assertSee('MS');
    }

    public function test_trait_devolve_webp_quadrado_do_tamanho_pedido(): void
    {
        Livewire::test(AvatarReceiver::class)
            ->set('photo', UploadedFile::fake()->image('a.png', 800, 500))
            ->call('process')
            ->assertHasNoErrors()
            ->assertSet('side', 256)
            ->assertSet('photo', null);
    }

    /** Recusa a falta da foto, o arquivo grande, o texto renomeado e a imagem corrompida. */
    public function test_trait_descarta_a_foto_tambem_quando_a_imagem_e_invalida(): void
    {
        $corrompida = "\x89PNG\r\n\x1a\n".str_repeat('x', 64);

        Livewire::test(AvatarReceiver::class)
            ->call('process')
            ->assertHasErrors(['photo' => 'required'])
            ->set('photo', UploadedFile::fake()->create('grande.png', 1500, 'image/png'))
            ->call('process')
            ->assertHasErrors(['photo' => 'max'])
            ->set('photo', UploadedFile::fake()->createWithContent('a.png', 'isto nao e uma imagem'))
            ->call('process')
            ->assertHasErrors('photo')
            ->assertSet('photo', null)
            ->set('photo', UploadedFile::fake()->createWithContent('a.png', $corrompida))
            ->call('process')
            ->assertHasErrors('photo')
            ->assertSet('photo', null);
    }
}
