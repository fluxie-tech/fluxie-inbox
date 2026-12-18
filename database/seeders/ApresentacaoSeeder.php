<?php

namespace Database\Seeders;

use App\Enums\AuditAction;
use App\Enums\ChannelStatus;
use App\Enums\ClosedReason;
use App\Enums\DeliveryStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\NoteOrigin;
use App\Enums\SectorStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\BotSession;
use App\Models\BusinessHour;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\QuickReply;
use App\Models\Sector;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Audit\Auditor;
use App\Services\Bot\Templates\Segments\Distribuidora;
use App\Services\Bot\WorkflowPublisher;
use App\Services\Inbox\Signature;
use App\Services\Inbox\TicketProtocol;
use App\Services\Setup\ApplySegment;
use App\Services\Setup\SetupState;
use App\Settings\CompanySettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

use function array_map;
use function array_push;
use function count;
use function explode;
use function in_array;
use function intdiv;
use function is_string;
use function json_encode;
use function min;
use function round;
use function sprintf;
use function usort;

/**
 * Instalação fictícia para as capturas do README e do site: "Casa Norte Distribuidora", com fila, atendimentos, Automação, 30 dias de
 * relatórios e auditoria. Roda em banco zerado (migrate:fresh --seed --seeder=ApresentacaoSeeder). Determinístico: listas fixas, sem
 * sorteio, e datas relativas a now() (o SLA estourado continua estourado). Ninguém tem foto: contatos e equipe aparecem com o monograma.
 * Não usa nada de Cenarios/. Sem nome nem dado de cliente real: telefones na faixa 5511900000xxx e e-mails @demo.local.
 */
class ApresentacaoSeeder extends Seeder
{
    use SoRodaEmAmbienteDeTeste;

    public const SENHA = 'demo12345';

    public const EMPRESA = 'Casa Norte Distribuidora';

    public const ADMIN_EMAIL = 'admin@demo.local';

    /** O contato da conversa aberta da captura principal (atendimento da Camila, com 8 mensagens e a nota privada). */
    public const CONVERSA_PRINCIPAL = 'Marcelo Antunes';

    /** Meta do SLA da apresentação: a fila tem 2 estourados (36 e 40 min) e 3 perto do limite (a partir de 24 min). */
    private const SLA_MINUTOS = 30;

    private const DIAS_DE_RELATORIO = 30;

    /** @var list<array{0: string, 1: string|null}> nome e empresa; do 0 ao 13 a fila, do 14 ao 19 em atendimento, 20 e 21 na Automação */
    private const CONTATOS = [
        ['Roberto Almeida', 'Almeida Materiais de Construção'], ['Juliana Rocha', null], ['Carlos Eduardo Nunes', 'Nunes & Filhos Ferragens'],
        ['Vanessa Gomes', 'Construtora Gomes'], ['Anderson Pereira', 'Oficina Pereira'], ['Luciana Barbosa', null],
        ['Felipe Cardoso', 'Cardoso Reformas'], ['Márcia Ribeiro', 'Loja Ribeiro Tintas'], ['José Carlos Vieira', 'Vieira Engenharia'],
        ['Aline Teixeira', null], ['Rodrigo Mendes', 'Mendes Pisos e Revestimentos'], ['Simone Araújo', 'Araújo Decorações'],
        ['Paulo Henrique Dias', 'Dias Construções'], ['Tatiane Moreira', null], [self::CONVERSA_PRINCIPAL, 'Antunes Construtora'],
        ['Renata Campos', 'Campos Materiais'], ['Gustavo Lopes', 'Lopes Serralheria'], ['Cristina Fernandes', null],
        ['Sérgio Batista', 'Batista Casa e Obra'], ['Daniela Freitas', 'Freitas Arquitetura'], ['Thiago Nascimento', null],
        ['Elaine Correia', 'Correia Home Center'], ['Wagner Martins', 'Martins Elétrica e Hidráulica'], ['Fabiana Castro', null],
        ['Alexandre Pinto', 'Pinto Empreiteira'], ['Sandra Machado', 'Machado Materiais'], ['Leandro Ramos', 'Ramos Auto Mecânica'],
        ['Karina Duarte', null], ['Marcos Vinícius Azevedo', 'Azevedo Pinturas'], ['Débora Monteiro', null],
        ['Ricardo Santana', 'Santana Construções'], ['Bianca Cunha', 'Cunha Móveis Planejados'], ['Henrique Barros', 'Barros Instalações'],
        ['Cláudia Siqueira', null], ['Everton Farias', 'Farias Obras e Transportes'], ['Natália Pires', null],
        ['Douglas Cavalcanti', 'Cavalcanti Metalúrgica'], ['Viviane Prado', 'Prado Reformas'], ['Fábio Rezende', 'Rezende Materiais'],
        ['Mônica Torres', null],
    ];

    /**
     * Cada assunto: setor, pergunta, resposta da equipe, fecho do cliente e etiqueta da conversa.
     *
     * @var list<array{sector: string, ask: string, answer: string, thanks: string, tag: string}>
     */
    private const ASSUNTOS = [
        ['sector' => 'Vendas', 'tag' => 'Orçamento', 'ask' => 'Boa tarde! Preciso de cotação de 200 sacos de cimento CP II e 40 barras de vergalhão 10mm.', 'answer' => 'Boa tarde! Cimento CP II a R$ 38,90 o saco e vergalhão 10mm a R$ 62,00 a barra, com entrega inclusa acima de R$ 5.000. Posso fechar o pedido?', 'thanks' => 'Fechado, pode emitir o pedido. Obrigado!'],
        ['sector' => 'Vendas', 'tag' => 'Orçamento', 'ask' => 'Vocês têm tinta acrílica fosca 18L branco neve? Quanto fica o galão?', 'answer' => 'Temos em estoque. O galão de 18L sai por R$ 389,00 e, a partir de 6 unidades, por R$ 362,00.', 'thanks' => 'Perfeito, vou levar 8. Obrigada!'],
        ['sector' => 'Vendas', 'tag' => 'Pedido', 'ask' => 'Quero repetir o pedido da semana passada: 150 sacos de argamassa AC-III.', 'answer' => 'Claro! Já separei aqui. A entrega fica para amanhã até as 10h, tudo bem?', 'thanks' => 'Tudo certo, pode mandar.'],
        ['sector' => 'Financeiro', 'tag' => 'Boleto', 'ask' => 'Preciso da 2ª via do boleto da nota 48213, perdi o e-mail.', 'answer' => 'Já enviei a 2ª via por aqui. O vencimento segue em 20/12, sem juros.', 'thanks' => 'Recebi, obrigado!'],
        ['sector' => 'Financeiro', 'tag' => 'Boleto', 'ask' => 'Meu boleto venceu ontem. Ainda dá para pagar sem multa?', 'answer' => 'Pagando hoje, cobramos só 1 dia de juros. Vou gerar um boleto atualizado para você.', 'thanks' => 'Show, pago ainda hoje.'],
        ['sector' => 'SAC', 'tag' => 'Troca', 'ask' => 'Recebi 20 sacos de cimento e 3 vieram rasgados. Como faço a troca?', 'answer' => 'Sinto muito pelo transtorno! Pode mandar uma foto das embalagens? Já agendo a troca para amanhã.', 'thanks' => 'Enviei as fotos, obrigado pela rapidez.'],
        ['sector' => 'SAC', 'tag' => 'Entrega', 'ask' => 'Meu pedido 20931 está parado na transportadora desde segunda. Tem previsão?', 'answer' => 'Falei com a transportadora agora: o caminhão saiu para entrega e chega hoje até as 17h.', 'thanks' => 'Chegou agora, valeu!'],
        ['sector' => 'SAC', 'tag' => 'Entrega', 'ask' => 'Qual o prazo de entrega para Guarulhos? Preciso do material até sexta.', 'answer' => 'Para Guarulhos entregamos em até 24h úteis. Fechando hoje até as 15h, chega amanhã.', 'thanks' => 'Ótimo, vou fechar agora.'],
    ];

    /**
     * A fila: minutos de espera, assunto e contato. Vencem aos 30 min (SLA_MINUTOS) e avisam aos 24: 2 estourados e 3 perto do limite.
     *
     * @var list<array{0: int|float, 1: int}>
     */
    private const FILA = [
        [26, 0], [25, 1], [11, 2], [6, 0], [3, 1], [1, 2],
        [36, 4], [14, 3], [8, 3], [2, 4],
        [40, 6], [24.5, 7], [19, 5], [5, 7],
    ];

    /** A última mensagem de cada um da fila, na mesma ordem de FILA: o cliente insiste ou complementa o pedido, cada um do seu jeito. */
    private const SEGUIMENTOS = [
        'Consegue me passar também o valor do frete para Osasco?',
        'Só confirmando: o branco neve é o mesmo da última compra?',
        'Se puder entregar antes das 10h, melhor. Vamos concretar amanhã.',
        'Se eu fechar acima de 300 sacos, tem desconto?',
        'Preciso também de 4 rolos de lã e uma bandeja. Tem?',
        'Pode ser só 100 sacos dessa vez, na verdade.',
        'Preciso pagar hoje para não travar meu cadastro. Consegue ver?',
        'Pode mandar em PDF? O e-mail daqui não está abrindo.',
        'Se der, manda o boleto das duas notas juntas.',
        'Posso pagar via PIX no lugar do boleto?',
        'Já faz 4 dias e o cliente da obra está me cobrando.',
        'Fechando até as 15h chega amanhã mesmo, certo?',
        'Mandei as fotos também por e-mail, caso precise.',
        'Dá para confirmar a entrega para sexta antes do meio-dia?',
    ];

    /**
     * Os encerrados de hoje, por pessoa: chave, setor, quantos e quantos com a 1ª resposta acima do prazo. Com os atendimentos em
     * andamento, o SLA de hoje da Equipe fica em Bruno 80 % (4 de 5), Fernanda 92 % (12 de 13) e os outros em 100 %.
     *
     * @var list<array{0: string, 1: string, 2: int, 3: int}>
     */
    private const HOJE = [['camila', 'Vendas', 8, 0], ['bruno', 'SAC', 4, 1], ['fernanda', 'Financeiro', 12, 1], ['diego', 'SAC', 7, 0]];

    /** Atalho, setor (null = todos) e texto das respostas rápidas. */
    private const RESPOSTAS_RAPIDAS = [
        ['saudacao', null, 'Bom dia! Aqui é da Casa Norte Distribuidora. Em que posso ajudar?'],
        ['prazo', 'Vendas', 'O prazo de entrega é de 1 a 2 dias úteis para a Grande São Paulo, contado a partir da confirmação do pagamento.'],
        ['pix', 'Vendas', 'Para pagar no PIX, a chave é o CNPJ da Casa Norte Distribuidora. Me envie o comprovante por aqui que eu libero o pedido.'],
        ['boleto', 'Financeiro', 'Vou gerar a segunda via do boleto agora. Pode confirmar o CNPJ da empresa?'],
        ['encerrar', null, 'Obrigado pelo contato! Qualquer dúvida é só chamar por aqui.'],
    ];

    /**
     * Em atendimento: contato, assunto, atendente, minutos desde a abertura e minutos que o cliente espera (0 = já respondido).
     *
     * @var list<array{0: int, 1: int, 2: string, 3: int, 4: int}>
     */
    private const ATENDIMENTOS = [
        [14, 0, 'camila', 38, 2], [15, 3, 'fernanda', 27, 0], [16, 5, 'diego', 52, 5],
        [17, 1, 'bruno', 20, 0], [18, 6, 'diego', 33, 0], [19, 2, 'camila', 45, 0],
    ];

    /**
     * @var array<string, array{0: string, 1: UserRole, 2: list<string>}> chave, nome e papel; o e-mail é a chave@demo.local
     */
    private const EQUIPE = [
        'admin' => ['Ricardo Moreira', UserRole::ADMIN, ['Vendas', 'Financeiro', 'Comercial', 'SAC', 'Diretoria']],
        'supervisora' => ['Patrícia Souza', UserRole::SUPERVISOR, ['Vendas', 'Financeiro', 'Comercial', 'SAC', 'Diretoria']],
        'camila' => ['Camila Ferreira', UserRole::ATENDENTE, ['Vendas', 'Comercial']],
        'bruno' => ['Bruno Lima', UserRole::ATENDENTE, ['Vendas', 'SAC']],
        'fernanda' => ['Fernanda Costa', UserRole::ATENDENTE, ['Financeiro', 'Vendas']],
        'diego' => ['Diego Martins', UserRole::ATENDENTE, ['SAC', 'Financeiro']],
    ];

    /** Quem atende cada setor nos encerrados do relatório. */
    private const ATENDENTES_DO_SETOR = [
        'Vendas' => ['camila', 'bruno', 'fernanda'],
        'Financeiro' => ['fernanda', 'diego'],
        'SAC' => ['diego', 'bruno'],
    ];

    /** @var array<string, non-empty-list<int>> os índices de ASSUNTOS de cada setor */
    private const ASSUNTOS_DO_SETOR = ['Vendas' => [0, 1, 2], 'Financeiro' => [3, 4], 'SAC' => [5, 6, 7]];

    /** @var list<string> 5 de 10 em Vendas, 3 em Financeiro e 2 no SAC */
    private const SETORES_DO_RELATORIO = ['Vendas', 'Vendas', 'Vendas', 'Vendas', 'Vendas', 'Financeiro', 'Financeiro', 'Financeiro', 'SAC', 'SAC'];

    /** Fuso do banco (app.timezone): o timestamp não guarda fuso. */
    private string $banco;

    private CarbonImmutable $agora;

    private Channel $canal;

    /** @var array<string, User> */
    private array $equipe = [];

    /** @var array<string, Sector> */
    private array $setores = [];

    /** @var array<string, int> */
    private array $etiquetas = [];

    /** @var list<Contact> */
    private array $contatos = [];

    /** @var array<int, Sector|null> o setor de cada ticket, para a assinatura das mensagens */
    private array $setorDoTicket = [];

    public function run(): void
    {
        $this->exigirAmbienteDeTeste();

        $this->banco = config()->string('app.timezone');
        $this->agora = CarbonImmutable::now();

        $this->call([SectorSeeder::class, TagSeeder::class, DefaultWorkflowSeeder::class]);

        CompanySettings::save(['name' => self::EMPRESA, 'slaMinutes' => self::SLA_MINUTOS, 'slaTargetPercent' => 90]);
        SetupState::setSegment(ApplySegment::DISTRIBUIDORA);
        $this->expediente();
        $this->equipe();
        foreach (Sector::query()->where('status', SectorStatus::ATIVO)->get() as $setor) {
            $this->setores[$setor->name] = $setor;
        }

        foreach (Tag::query()->get() as $etiqueta) {
            $this->etiquetas[$etiqueta->name] = $etiqueta->id;
        }

        $versao = $this->canalEAutomacao();
        $this->contatos();
        $this->fila();
        $this->atendimentos();
        $this->naAutomacao($versao);
        $this->respostasRapidas();
        $this->encerrados();
        $this->auditoria();

        SetupState::markConcluded();
    }

    /** Seg a sex 8h às 18h e sábado 8h às 12h. */
    private function expediente(): void
    {
        BusinessHour::query()->delete();

        foreach ([1, 2, 3, 4, 5] as $dia) {
            BusinessHour::query()->create(['weekday' => $dia, 'opens_at' => '08:00:00', 'closes_at' => '18:00:00']);
        }

        BusinessHour::query()->create(['weekday' => 6, 'opens_at' => '08:00:00', 'closes_at' => '12:00:00']);
    }

    private function equipe(): void
    {
        $setores = Sector::query()->where('status', SectorStatus::ATIVO)->pluck('id', 'name');

        foreach (self::EQUIPE as $chave => [$nome, $papel, $nomesDosSetores]) {
            $usuario = User::factory()->create([
                'name' => $nome, 'email' => $chave.'@demo.local', 'password' => self::SENHA, 'role' => $papel, 'active' => true, 'email_verified_at' => $this->agora,
            ]);
            $usuario->sectors()->sync(array_map(fn (string $s): mixed => $setores[$s], $nomesDosSetores));
            $this->equipe[$chave] = $usuario;
        }
    }

    /** O canal conectado e a Automação "Distribuidora" publicada e ativa nele. Devolve o id da versão publicada. */
    private function canalEAutomacao(): int
    {
        $canal = Channel::withoutEvents(fn (): Channel => Channel::query()->updateOrCreate(['waha_session' => 'default'], [
            'name' => 'WhatsApp Vendas', 'phone' => '5511900000000', 'status' => ChannelStatus::WORKING, 'active' => true, 'last_event_at' => $this->agora,
        ]));
        $publicador = app(WorkflowPublisher::class);
        $fluxo = $publicador->create('Distribuidora', $this->equipe['admin'], Distribuidora::key());
        $versao = $publicador->publish($fluxo, $this->equipe['admin']);
        $publicador->activate($fluxo, $canal);
        $this->canal = $canal->refresh();

        return $versao->id;
    }

    private function contatos(): void
    {
        foreach (self::CONTATOS as $i => [$nome, $empresa]) {
            $contato = Contact::withoutEvents(fn (): Contact => Contact::query()->create([
                'wa_id' => sprintf('5511900000%03d@c.us', $i + 1), 'name' => $nome, 'company' => $empresa,
            ]));
            $etiquetas = [$empresa === null ? 'PF' : 'PJ', ...(in_array($i, [0, 14, 24], true) ? ['VIP'] : []), ...($i === 9 ? ['Em atraso'] : []), ...(in_array($i, [20, 21], true) ? ['Novo'] : [])];
            $contato->tags()->attach(array_map(fn (string $e): int => $this->etiquetas[$e], $etiquetas));
            $this->contatos[] = $contato;
        }
    }

    /** 14 esperando, em 3 setores; os 5 do fim da lista passam do aviso ou do vencimento. */
    private function fila(): void
    {
        foreach (self::FILA as $i => [$minutos, $assunto]) {
            $a = self::ASSUNTOS[$assunto];
            $desde = $this->agora->subSeconds((int) round($minutos * 60));
            $aviso = $desde->addMinutes(self::SLA_MINUTOS * 0.8);
            $prazo = $desde->addMinutes(self::SLA_MINUTOS);
            $contato = $this->contatos[$i];
            // O cliente volta a escrever depois do aviso do protocolo, sempre antes de agora (o card mostra essa última mensagem).
            $volta = $desde->addSeconds(min((int) round($minutos * 60) - 10, 15 + (int) round($minutos * 30)));
            $id = $this->ticket($contato, $a['sector'], null, TicketStatus::AGUARDANDO, $desde, [
                'waiting_since' => $this->grava($desde), 'last_inbound_at' => $this->grava($volta),
                'sla_warn_at' => $this->grava($aviso), 'sla_due_at' => $this->grava($prazo),
                'sla_warned_at' => $aviso->lte($this->agora) ? $this->grava($aviso) : null,
                'sla_breached_at' => $prazo->lte($this->agora) ? $this->grava($prazo) : null,
            ]);
            $this->abertura($id, $contato, $a['sector'], $desde, $a['ask']);

            $this->mensagem($id, $contato, MessageDirection::IN, MessageOrigin::CONTATO, null, self::SEGUIMENTOS[$i], $volta);

            if ($prazo->lte($this->agora)) {
                $this->evento($id, 'sla_breached', $prazo, null, ['waiting_since' => $desde->utc()->toIso8601String(), 'due_at' => $prazo->utc()->toIso8601String()]);
            }

            if ($i % 2 === 0) {
                $this->etiqueta($id, $a['tag']);
            }
        }
    }

    /** 6 em atendimento; o primeiro é a conversa aberta da captura principal (8 mensagens e a nota privada). */
    private function atendimentos(): void
    {
        foreach (self::ATENDIMENTOS as $i => [$indice, $assunto, $chave, $aberto, $espera]) {
            $a = self::ASSUNTOS[$assunto];
            $contato = $this->contatos[$indice];
            $atendente = $this->equipe[$chave];
            $abertura = $this->agora->subMinutes($aberto);
            $resposta = $abertura->addMinutes(4);
            $desde = $espera > 0 ? $this->agora->subMinutes($espera) : null;
            $id = $this->ticket($contato, $a['sector'], $atendente, TicketStatus::EM_ATENDIMENTO, $abertura, [
                'first_human_reply_at' => $this->grava($resposta), 'first_wait_started_at' => $this->grava($abertura), 'last_outbound_at' => $this->grava($resposta),
                'last_inbound_at' => $this->grava($desde ?? $abertura),
                'waiting_since' => $desde === null ? null : $this->grava($desde),
                'sla_warn_at' => $desde === null ? null : $this->grava($desde->addMinutes(self::SLA_MINUTOS * 0.8)),
                'sla_due_at' => $desde === null ? null : $this->grava($desde->addMinutes(self::SLA_MINUTOS)),
            ]);
            $this->abertura($id, $contato, $a['sector'], $abertura, $i === 0 ? 'Bom dia! Preciso de cotação de cimento e vergalhão para uma obra em Osasco.' : $a['ask']);
            $this->evento($id, 'claimed', $resposta, $atendente->id);
            $this->etiqueta($id, $a['tag']);

            if ($i === 0) {
                $this->conversaPrincipal($id, $contato, $atendente, $abertura);

                continue;
            }

            $this->mensagem($id, $contato, MessageDirection::OUT, MessageOrigin::PAINEL, $atendente, $a['answer'], $resposta);

            if ($desde !== null) {
                $this->mensagem($id, $contato, MessageDirection::IN, MessageOrigin::CONTATO, null, $a['thanks'], $desde);
            }
        }
    }

    /** As mensagens 3 a 8 da conversa principal, mais a nota privada: a oitava é do cliente e espera há 2 min. */
    private function conversaPrincipal(int $ticket, Contact $contato, User $atendente, CarbonImmutable $abertura): void
    {
        $falas = [
            [4, true, 'Bom dia, Marcelo! Aqui é a Camila, da Casa Norte. Quantos sacos e quantas barras você precisa?'],
            [7, false, '300 sacos de CP II e 80 barras de vergalhão de 10mm. A entrega é no endereço da obra.'],
            [9, true, 'Perfeito. Cimento CP II a R$ 38,90 o saco e vergalhão 10mm a R$ 62,00 a barra: R$ 16.630,00 com a entrega inclusa.'],
            [16, false, 'Consegue entregar na quinta de manhã? E tem desconto no PIX?'],
            [18, true, 'Quinta de manhã é possível, os caminhões saem às 7h. No PIX faço 3% de desconto: R$ 16.131,10.'],
        ];

        foreach ($falas as [$minutos, $equipe, $texto]) {
            $quando = $abertura->addMinutes($minutos);
            $equipe
                ? $this->mensagem($ticket, $contato, MessageDirection::OUT, MessageOrigin::PAINEL, $atendente, $texto, $quando)
                : $this->mensagem($ticket, $contato, MessageDirection::IN, MessageOrigin::CONTATO, null, $texto, $quando);
        }

        $this->mensagem($ticket, $contato, MessageDirection::IN, MessageOrigin::CONTATO, null, 'Fechado no PIX! Me manda a chave.', $this->agora->subMinutes(2));
        DB::table('ticket_notes')->insert([
            'ticket_id' => $ticket, 'user_id' => $atendente->id, 'origin' => NoteOrigin::EQUIPE->value, 'created_at' => $this->grava($abertura->addMinutes(19)),
            'body' => 'Cliente antigo, costuma fechar no PIX. Confirmar o endereço da obra antes de despachar.',
        ]);
    }

    /** 2 na triagem da Automação: um no menu e outro pedindo o CNPJ. */
    private function naAutomacao(int $versao): void
    {
        $menu = "Olá, %s! Bem-vindo a Casa Norte Distribuidora.\nComo podemos ajudar? Responda com o número da opção:\n1 - Pedido ou orçamento\n2 - 2ª via de boleto\n3 - Entrega\n4 - Troca ou devolução\n5 - Falar com meu vendedor";

        foreach ([[20, 1, 'menu', 'menu'], [21, 3, 'pedido_cnpj', 'input']] as $i => [$indice, $minutos, $no, $espera]) {
            $contato = $this->contatos[$indice];
            $abertura = $this->agora->subMinutes($minutos);
            $id = $this->ticket($contato, null, null, TicketStatus::PENDENTE, $abertura, ['last_inbound_at' => $this->grava($i === 0 ? $abertura : $abertura->addMinute())]);
            $this->evento($id, 'opened', $abertura);
            $this->evento($id, 'bot_started', $abertura, null, ['workflow_version_id' => $versao]);
            $this->mensagem($id, $contato, MessageDirection::IN, MessageOrigin::CONTATO, null, 'Oi, bom dia', $abertura);
            $this->mensagem($id, $contato, MessageDirection::OUT, MessageOrigin::BOT, null, sprintf($menu, explode(' ', (string) $contato->name)[0]), $abertura->addSeconds(5));

            if ($i === 1) {
                $this->mensagem($id, $contato, MessageDirection::IN, MessageOrigin::CONTATO, null, '1', $abertura->addMinute());
                $this->mensagem($id, $contato, MessageDirection::OUT, MessageOrigin::BOT, null, 'Para localizar seu cadastro, informe o CNPJ da empresa:', $abertura->addMinute()->addSeconds(4));
            }

            BotSession::query()->create([
                'ticket_id' => $id, 'workflow_version_id' => $versao, 'node_id' => $no, 'vars' => ['nome' => (string) $contato->name], 'attempts' => 0,
                'waiting' => $espera, 'expires_at' => $this->agora->addMinutes(5), 'state' => BotSession::ACTIVE,
            ]);
        }
    }

    private function respostasRapidas(): void
    {
        foreach (self::RESPOSTAS_RAPIDAS as [$atalho, $setor, $texto]) {
            QuickReply::query()->create(['shortcut' => $atalho, 'body' => $texto, 'sector_id' => $setor === null ? null : $this->setores[$setor]->id]);
        }
    }

    /**
     * 30 dias de encerrados: por volta de 25 por dia útil, poucos no sábado e nenhum no domingo. De cada 10 respostas, 9 saem em
     * 2 a 7 min e 1 em 31 a 45 min: mediana de uns 4 min e 90% dentro do SLA de 30 min.
     */
    private function encerrados(): void
    {
        $hoje = $this->agora->setTimezone(config()->string('app.display_timezone'))->startOfDay();
        $respostas = [2, 3, 4, 3, 4, 5, 4, 6, 7];
        $tickets = $mensagens = [];
        $k = 0;

        for ($i = self::DIAS_DE_RELATORIO - 1; $i >= 1; $i--) {
            $dia = $hoje->subDays($i);
            $sabado = $dia->dayOfWeek === 6;
            $quantos = match ($dia->dayOfWeek) {
                0 => 0,
                6 => 8 + $i % 3,
                default => 22 + $i * 5 % 7,
            };

            for ($j = 0; $j < $quantos; $j++, $k++) {
                $minutosDoDia = 480 + intdiv($j * ($sabado ? 170 : 510), $quantos) + $j * 11 % 9;
                $abre = $dia->setTime(intdiv($minutosDoDia, 60), $minutosDoDia % 60, $k * 29 % 60);
                $atraso = $k % 10 === 9 ? 31 + $k * 7 % 15 : $respostas[$k % 10];
                $responde = $abre->addMinutes($atraso)->addSeconds($k * 17 % 41);
                $agradece = $responde->addMinutes(2);
                $fecha = $agradece->addMinute();

                if ($fecha->gt($this->agora)) {
                    continue;
                }

                $setor = self::SETORES_DO_RELATORIO[$k * 3 % 10];
                $assuntos = self::ASSUNTOS_DO_SETOR[$setor];
                $a = self::ASSUNTOS[$assuntos[intdiv($k, 3) % count($assuntos)]];
                $pool = self::ATENDENTES_DO_SETOR[$setor];
                $atendente = $this->equipe[$pool[intdiv($k, 3) % count($pool)]];
                $contato = $this->contatos[$k * 7 % count($this->contatos)];
                $tickets[] = [$contato, $setor, $atendente, $abre, $responde, $fecha];
                $mensagens[] = [$contato, $atendente, $setor, $a, $abre, $responde, $agradece];
            }
        }

        foreach ($this->hoje($hoje, $k) as [$ticket, $mensagem]) {
            $tickets[] = $ticket;
            $mensagens[] = $mensagem;
        }

        foreach ($tickets as $n => [$contato, $setor, $atendente, $abre, $responde, $fecha]) {
            $id = DB::table('tickets')->insertGetId([
                'protocol' => TicketProtocol::next($abre), 'contact_id' => $contato->id, 'channel_id' => $this->canal->id, 'sector_id' => $this->setores[$setor]->id,
                'assigned_user_id' => $atendente->id, 'status' => TicketStatus::ENCERRADO->value, 'opened_at' => $this->grava($abre),
                'first_wait_started_at' => $this->grava($abre), 'first_human_reply_at' => $this->grava($responde), 'last_inbound_at' => $this->grava($mensagens[$n][6]),
                'last_outbound_at' => $this->grava($responde), 'closed_at' => $this->grava($fecha), 'closed_reason' => ClosedReason::MANUAL->value,
                'created_at' => $this->grava($abre), 'updated_at' => $this->grava($fecha),
            ]);
            [, , , $a, , , $agradece] = $mensagens[$n];
            $this->setorDoTicket[$id] = $this->setores[$setor];
            $this->mensagem($id, $contato, MessageDirection::IN, MessageOrigin::CONTATO, null, $a['ask'], $abre);
            $this->mensagem($id, $contato, MessageDirection::OUT, MessageOrigin::PAINEL, $atendente, $a['answer'], $responde);
            $this->mensagem($id, $contato, MessageDirection::IN, MessageOrigin::CONTATO, null, $a['thanks'], $agradece);
        }
    }

    /**
     * Os encerrados de hoje (HOJE), abertos entre 8h e uma hora atrás (até 17h em dia útil, até 11h no sábado, para fechar dentro do
     * expediente), para a resposta e o fechamento caberem antes de agora. A atrasada de cada pessoa fica no meio da fila dela e leva de
     * 33 a 45 min. No domingo e sem expediente suficiente (antes das 9h), nada é gerado.
     *
     * @return list<array{0: array{0: Contact, 1: string, 2: User, 3: CarbonImmutable, 4: CarbonImmutable, 5: CarbonImmutable}, 1: array{0: Contact, 1: User, 2: string, 3: array{sector: string, ask: string, answer: string, thanks: string, tag: string}, 4: CarbonImmutable, 5: CarbonImmutable, 6: CarbonImmutable}}>
     */
    private function hoje(CarbonImmutable $inicioDoDia, int $k): array
    {
        if ($inicioDoDia->dayOfWeek === 0) {
            return [];
        }

        $inicio = $inicioDoDia->setTime(8, 0);
        $fim = min($this->agora->subMinutes(55), $inicioDoDia->setTime($inicioDoDia->dayOfWeek === 6 ? 11 : 17, 0));

        if ($fim->lte($inicio)) {
            return [];
        }

        $respostas = [2, 3, 4, 3, 4, 5, 4, 6, 7];
        $fila = [];

        foreach (self::HOJE as [$chave, $setor, $quantos, $atrasados]) {
            for ($j = 0; $j < $quantos; $j++) {
                $fila[] = [$j / $quantos, $chave, $setor, $j === intdiv($quantos, 2) && $atrasados > 0, $j];
            }
        }

        usort($fila, fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        $passo = $inicio->diffInSeconds($fim) / count($fila);
        $itens = [];

        foreach ($fila as $n => [, $chave, $setor, $atrasada, $j]) {
            $abre = $inicio->addSeconds((int) round($n * $passo));
            $responde = $abre->addMinutes($atrasada ? 33 + $n % 12 : $respostas[($k + $n) % 9])->addSeconds($n * 17 % 41);
            $agradece = $responde->addMinutes(2);
            $assuntos = self::ASSUNTOS_DO_SETOR[$setor];
            $a = self::ASSUNTOS[$assuntos[$j % count($assuntos)]];
            $contato = $this->contatos[($k + $n * 7) % count($this->contatos)];
            $atendente = $this->equipe[$chave];
            $itens[] = [[$contato, $setor, $atendente, $abre, $responde, $agradece->addMinute()], [$contato, $atendente, $setor, $a, $abre, $responde, $agradece]];
        }

        return $itens;
    }

    /** Uns 40 registros da última semana pelo Auditor (entradas de 3 pessoas por dia e as mudanças de configuração), com a data voltada no tempo. */
    private function auditoria(): void
    {
        $admin = $this->equipe['admin'];
        $eventos = [];

        for ($d = 6; $d >= 0; $d--) {
            $eventos[] = [$d, '08:05', AuditAction::Login, 'admin', null, []];
            $eventos[] = [$d, '08:10', AuditAction::Login, 'supervisora', null, []];
            $eventos[] = [$d, '07:55', AuditAction::Login, 'camila', null, []];
            $eventos[] = [$d, '18:02', AuditAction::Logout, 'camila', null, []];
        }

        array_push(
            $eventos,
            [6, '09:12', AuditAction::UserCreated, 'admin', 'Diego Martins', ['role' => 'atendente']],
            [6, '09:15', AuditAction::UserUpdated, 'admin', 'Diego Martins', ['fields' => ['sectors']]],
            [6, '09:40', AuditAction::ChannelCreated, 'admin', 'default', []],
            [5, '10:02', AuditAction::SlaUpdated, 'admin', null, ['minutos' => self::SLA_MINUTOS, 'meta' => 90]],
            [5, '10:20', AuditAction::AccentPaletteUpdated, 'admin', 'Oceano', []],
            [5, '14:30', AuditAction::UserRoleChanged, 'admin', 'Patrícia Souza', ['from' => 'atendente', 'to' => 'supervisor']],
            [4, '11:00', AuditAction::BackupManualRequested, 'admin', null, []],
            [4, '11:03', AuditAction::BackupDownloaded, 'admin', 'backup-'.$this->agora->subDays(4)->format('Y-m-d').'.zip', []],
            [3, '08:40', AuditAction::LoginFailed, null, 'camila@demo.local', []],
            [3, '08:41', AuditAction::LoginFailed, null, 'camila@demo.local', []],
            [3, '15:10', AuditAction::UserUpdated, 'admin', 'Bruno Lima', ['fields' => ['max_tickets']]],
            [2, '09:30', AuditAction::CallSettingsUpdated, 'admin', null, ['reject' => true]],
            [2, '16:00', AuditAction::AccessContactUpdated, 'admin', $admin->name, []],
            [1, '18:30', AuditAction::BackupManualRequested, 'admin', null, []],
            [0, '08:20', AuditAction::UserPasswordSet, 'admin', 'Fernanda Costa', []],
        );

        $fuso = config()->string('app.display_timezone');

        foreach ($eventos as $n => [$dias, $hora, $acao, $quem, $assunto, $detalhe]) {
            $quando = CarbonImmutable::parse($this->agora->setTimezone($fuso)->subDays($dias)->format('Y-m-d').' '.$hora, $fuso);

            // Um horário de hoje que ainda não chegou não é gravado.
            if ($quando->gt($this->agora)) {
                continue;
            }

            Auditor::record($acao, $quem === null ? null : $this->equipe[$quem], $assunto, $detalhe);
            AuditLog::query()->whereKey(AuditLog::query()->max('id'))->update(['created_at' => $this->grava($quando), 'ip' => '203.0.113.'.(10 + $n % 4)]);
        }
    }

    /**
     * Ticket aberto por inserção direta (sem eventos de tela nem broadcast) com o protocolo do app.
     *
     * @param  array<string, mixed>  $extra
     */
    private function ticket(Contact $contato, ?string $setor, ?User $atendente, TicketStatus $status, CarbonImmutable $abre, array $extra = []): int
    {
        $id = DB::table('tickets')->insertGetId([
            'protocol' => TicketProtocol::next($abre), 'contact_id' => $contato->id, 'channel_id' => $this->canal->id,
            'sector_id' => $setor === null ? null : $this->setores[$setor]->id, 'assigned_user_id' => $atendente?->id, 'status' => $status->value,
            'opened_at' => $this->grava($abre), 'last_inbound_at' => $this->grava($abre), 'created_at' => $this->grava($abre), 'updated_at' => $this->grava($this->agora),
            ...$extra,
        ]);
        $this->setorDoTicket[$id] = $setor === null ? null : $this->setores[$setor];

        return $id;
    }

    /** A abertura de quem entra pela Automação: a mensagem do cliente, o aviso do protocolo e os eventos. */
    private function abertura(int $ticket, Contact $contato, string $setor, CarbonImmutable $abre, string $pergunta): void
    {
        $protocolo = DB::table('tickets')->where('id', $ticket)->value('protocol');
        $this->mensagem($ticket, $contato, MessageDirection::IN, MessageOrigin::CONTATO, null, $pergunta, $abre);
        $this->mensagem($ticket, $contato, MessageDirection::OUT, MessageOrigin::BOT, null, sprintf('Certo! Seu protocolo é %s. Você entrou na fila de %s.', is_string($protocolo) ? $protocolo : '', $setor), $abre->addSeconds(8));
        $this->evento($ticket, 'opened', $abre);
        // Como a Automação grava ao entregar a um setor (TransferTicket): da fila geral (sem setor) para o setor.
        $this->evento($ticket, 'transferred', $abre->addSeconds(8), null, ['from_sector' => null, 'to_sector' => $this->setores[$setor]->id]);
    }

    private function mensagem(int $ticket, Contact $contato, MessageDirection $direcao, MessageOrigin $origem, ?User $autor, string $texto, CarbonImmutable $quando): void
    {
        $assinada = $autor === null ? $texto : Signature::apply($texto, $autor, $this->setorDoTicket[$ticket] ?? null);
        $entrega = match (true) {
            $direcao === MessageDirection::IN => null,
            $origem === MessageOrigin::PAINEL => DeliveryStatus::READ->value,
            default => DeliveryStatus::DELIVERED->value,
        };
        DB::table('messages')->insert([
            'ticket_id' => $ticket, 'channel_id' => $this->canal->id, 'contact_id' => $contato->id, 'direction' => $direcao->value, 'type' => 'text', 'body' => $assinada,
            'origin' => $origem->value, 'author_user_id' => $autor?->id, 'sent_at' => $this->grava($quando), 'delivery_status' => $entrega,
            'delivered_at' => $entrega === null ? null : $this->grava($quando->addSecond()), 'read_at' => $entrega === DeliveryStatus::READ->value ? $this->grava($quando->addSeconds(30)) : null,
            'auto_reply' => false, 'created_at' => $this->grava($quando), 'updated_at' => $this->grava($quando),
        ]);
    }

    /** @param  array<string, mixed>  $payload */
    private function evento(int $ticket, string $tipo, CarbonImmutable $quando, ?int $ator = null, array $payload = []): void
    {
        DB::table('ticket_events')->insert([
            'ticket_id' => $ticket, 'type' => $tipo, 'actor_user_id' => $ator, 'payload' => $payload === [] ? null : json_encode($payload), 'created_at' => $this->grava($quando),
        ]);
    }

    private function etiqueta(int $ticket, string $nome): void
    {
        Ticket::query()->findOrFail($ticket)->tags()->attach($this->etiquetas[$nome]);
    }

    private function grava(CarbonImmutable $quando): string
    {
        return $quando->setTimezone($this->banco)->format('Y-m-d H:i:s');
    }
}
