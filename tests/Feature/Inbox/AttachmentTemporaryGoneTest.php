<?php

namespace Tests\Feature\Inbox;

use App\Services\Inbox\AttachmentRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Tests\TestCase;

class AttachmentTemporaryGoneTest extends TestCase
{
    /** O Livewire apaga os temporários com mais de 24 h quando qualquer pessoa sobe um arquivo; a bandeja aberta de outra pode apontar para um deles. */
    public function test_temporario_do_livewire_que_sumiu_do_disco_e_arquivo_ilegivel(): void
    {
        Storage::fake('local');
        $upload = UploadedFile::fake()->image('foto.png');
        $name = TemporaryUploadedFile::generateHashNameWithOriginalNameEmbedded($upload);
        FileUploadConfiguration::storage()->put(FileUploadConfiguration::path($name, false), $upload->getContent());
        $file = TemporaryUploadedFile::createFromLivewire($name);
        $this->assertIsArray(AttachmentRules::inspect($file));

        FileUploadConfiguration::storage()->delete(FileUploadConfiguration::path($name, false));

        $this->assertSame('Não foi possível receber o arquivo '.$file->getClientOriginalName().'.', AttachmentRules::validate($file));
    }
}
