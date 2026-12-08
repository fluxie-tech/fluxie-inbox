<?php

namespace Database\Seeders;

use App\Services\Setup\SetupState;
use Database\Seeders\Cenarios\AlertasDoSino;
use Database\Seeders\Cenarios\AudiosDaConversa;
use Database\Seeders\Cenarios\BolhasComoWhatsapp;
use Database\Seeders\Cenarios\BolhasDeTamanhosVariados;
use Database\Seeders\Cenarios\CanalConectado;
use Database\Seeders\Cenarios\CartoesComDetalhes;
use Database\Seeders\Cenarios\ConversaDaAutomacao;
use Database\Seeders\Cenarios\ConversaDeDoisDias;
use Database\Seeders\Cenarios\EncerradosComMotivo;
use Database\Seeders\Cenarios\EtiquetasDosDoisEscopos;
use Database\Seeders\Cenarios\FilaCheia;
use Database\Seeders\Cenarios\FilaDe150ComConversaLonga;
use Database\Seeders\Cenarios\MidiasDaConversa;
use Database\Seeders\Cenarios\NomesLongos;
use Database\Seeders\Cenarios\NotaInterna;
use Database\Seeders\Cenarios\RelatoriosDoMes;
use Database\Seeders\Cenarios\TicketsComSla;
use Database\Seeders\Cenarios\TicketsEmTodosOsEstados;
use Database\Seeders\Cenarios\UsuariosDeTeste;
use Illuminate\Database\Seeder;

/** Dados para a conferência visual: cada cenário é uma classe em `Cenarios/`. Só roda em `local` e `testing`. */
class AmbienteDeTesteSeeder extends Seeder
{
    use SoRodaEmAmbienteDeTeste;

    public const ADMIN_EMAIL = 'dev@teste.local';

    public const ATENDENTE_EMAIL = 'atendente@teste.local';

    public const SENHA = 'secret123';

    public function run(): void
    {
        $this->exigirAmbienteDeTeste();

        $this->call([
            SectorSeeder::class,
            TagSeeder::class,
            DefaultWorkflowSeeder::class,
            UsuariosDeTeste::class,
            CanalConectado::class,
            TicketsEmTodosOsEstados::class,
            NomesLongos::class,
            BolhasDeTamanhosVariados::class,
            BolhasComoWhatsapp::class,
            EtiquetasDosDoisEscopos::class,
            NotaInterna::class,
            ConversaDaAutomacao::class,
            ConversaDeDoisDias::class,
            AlertasDoSino::class,
            TicketsComSla::class,
            CartoesComDetalhes::class,
            EncerradosComMotivo::class,
            AudiosDaConversa::class,
            MidiasDaConversa::class,
            RelatoriosDoMes::class,
            FilaCheia::class,
            FilaDe150ComConversaLonga::class,
        ]);

        SetupState::markConcluded();
    }
}
