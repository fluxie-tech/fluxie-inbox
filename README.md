<h1 align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="site/public/imagens/banner-escuro.svg">
    <img src="site/public/imagens/banner-claro.svg" alt="Fluxie Inbox">
  </picture>
</h1>

<p align="center"><strong>Atendimento por WhatsApp no seu servidor, sem ninguém esquecido na fila.</strong></p>

<p align="center">
  <a href="https://fluxie-tech.github.io/fluxie-inbox/">Documentação</a> ·
  <a href="https://fluxie-tech.github.io/fluxie-inbox/instalar/">Instalação</a> ·
  <a href="https://github.com/fluxie-tech/fluxie-inbox/releases">Novidades</a> ·
  <a href="https://github.com/fluxie-tech/fluxie-inbox/issues/new/choose">Reportar problema</a>
</p>

<p align="center">
  <a href="https://github.com/fluxie-tech/fluxie-inbox/releases"><img src="https://img.shields.io/github/v/release/fluxie-tech/fluxie-inbox?style=flat" alt="Última versão"></a>
  <a href="https://github.com/fluxie-tech/fluxie-inbox/actions/workflows/tests.yml"><img src="https://img.shields.io/github/actions/workflow/status/fluxie-tech/fluxie-inbox/tests.yml?branch=main&amp;style=flat&amp;label=testes" alt="Testes"></a>
  <a href="LICENSE"><img src="https://img.shields.io/github/license/fluxie-tech/fluxie-inbox?style=flat&amp;label=licen%C3%A7a" alt="Licença"></a>
  <a href="docker/base/Dockerfile"><img src="https://img.shields.io/badge/php-8.5-777BB4?style=flat" alt="PHP 8.5"></a>
  <a href="composer.json"><img src="https://img.shields.io/badge/dynamic/json?url=https://raw.githubusercontent.com/fluxie-tech/fluxie-inbox/main/composer.json&amp;query=$.require%5B%22laravel/framework%22%5D&amp;label=laravel&amp;style=flat" alt="Versão do Laravel"></a>
</p>

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="site/public/imagens/fila-escuro.webp">
    <img src="site/public/imagens/fila-claro.webp" alt="Fila de atendimento com a conversa de Marcelo Antunes aberta: lista por tempo de espera à esquerda, mensagens com nota privada no centro e dados do contato e do ticket à direita">
  </picture>
</p>

<p align="center">
  <img src="site/public/imagens/fluxo-principal.gif" alt="Mensagem chega à Fila, a atendente abre, responde e encerra com motivo e resumo">
</p>

## Por que o Fluxie Inbox

O Fluxie Inbox é uma central de atendimento por WhatsApp para pequenas e médias empresas que querem a conversa dos clientes organizada, sem alugar um serviço de terceiros.

- **Os dados ficam na sua casa.** Ele roda no servidor da empresa, instalado pelo Coolify, com backup e restauração pela própria tela. Não é um serviço alugado.
- **WhatsApp sem custo por conversa da Meta.** A conexão usa o número que a empresa já tem, pelo [WAHA](https://waha.devlike.pro/), sem a API oficial.
- **Feito para quem atende o dia todo.** A interface é toda em português, sem jargão e com poucos cliques; funciona no computador e no celular.
- **O supervisor no controle.** SLA, relatórios e auditoria são o centro do produto, não um extra: dá para saber quem está atrasado e o que cada pessoa fez.

Em produção com número real desde 27/11/2026.

## Recursos por papel

O painel é o mesmo para todos; o que cada pessoa vê depende do papel.

### 💬 Atendente

- **Fila por setor:** a lista mostra quem espera e há quanto tempo; o atendente pega a conversa e responde.
- **Ticket com protocolo** para cada atendimento, que o atendente pode transferir para outro setor ou pessoa, ou encerrar com motivo e resumo.
- **Nota privada**, que só a equipe enxerga, e **respostas rápidas** para o que se repete.
- **Celular:** a Fila, a conversa e os detalhes do contato andam em passos, em tela de 390 px.
- **Tempo real:** mensagens, selos da Fila e o sino de alertas atualizam sem recarregar a página.

### 📊 Supervisor

- **SLA e Equipe:** quem está online, a carga de cada pessoa e os clientes esperando além do prazo.
- **Redistribuição** de conversas entre a equipe, com **etiquetas** e respostas rápidas mantidas pelo supervisor.
- **Automação sem código:** editor visual de fluxos (início, horário, mensagem, menu de setores) que atende o cliente antes da Fila. O template **Distribuidora** já vem pronto.
- **Relatórios** de atendimentos, primeira resposta e SLA cumprido.
- **Auditoria** das ações do sistema, com data, grupo e endereço IP.

### 🛠️ Administrador

- **Canais:** conecta o número lendo o QR no WhatsApp.
- **Setores, horário de atendimento, empresa e usuários.**
- **Backup e restauração** pela tela, com download dos arquivos.
- **Atualização pelo app:** depois de ligar o Coolify ao app (um token de API em **Configuração → Sistema**), o botão **Atualizar** aparece quando há versão nova.

## Galeria

### Automação

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="site/public/imagens/automacao-escuro.webp">
  <img src="site/public/imagens/automacao-claro.webp" alt="Editor visual da Automação Distribuidora: blocos de início, horário, mensagem e menu de setores ligados por linhas">
</picture>

### Relatórios

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="site/public/imagens/relatorios-escuro.webp">
  <img src="site/public/imagens/relatorios-claro.webp" alt="Relatórios dos últimos 30 dias: atendimentos, primeira resposta, SLA cumprido e clientes esperando além do prazo">
</picture>

### Auditoria

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="site/public/imagens/auditoria-escuro.webp">
  <img src="site/public/imagens/auditoria-claro.webp" alt="Auditoria do sistema: quem entrou, pediu backup ou criou canal, com data, grupo e endereço IP">
</picture>

### No celular

<p>
  <img src="site/public/imagens/fila-celular.webp" alt="Fila no celular, com os atendimentos em espera, o tempo de cada um e a barra de navegação inferior" width="260">
  &nbsp;
  <img src="site/public/imagens/conversa-celular.webp" alt="Conversa no celular, com as respostas do atendente, uma nota privada e o campo de mensagem" width="260">
</p>

<details>
<summary><strong>Equipe e SLA</strong></summary>
<br>

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="site/public/imagens/equipe-escuro.webp">
  <img src="site/public/imagens/equipe-claro.webp" alt="Painel da Equipe: quem está online, a carga de cada pessoa, primeira resposta e SLA do dia">
</picture>

</details>

<details>
<summary><strong>Canal com QR</strong></summary>
<br>

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="site/public/imagens/canal-qr-escuro.webp">
  <img src="site/public/imagens/canal-qr-claro.webp" alt="Cartão de um número aguardando pareamento, com o QR para escanear no WhatsApp">
</picture>

</details>

<details>
<summary><strong>Backup</strong></summary>
<br>

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="site/public/imagens/backup-escuro.webp">
  <img src="site/public/imagens/backup-claro.webp" alt="Tela de Backup: situação do último backup e a lista de arquivos guardados, com Restaurar e Baixar">
</picture>

</details>

## Instalação rápida

Você precisa de um servidor com Docker rodando o [Coolify](https://coolify.io/) v4 e de um domínio (ou subdomínio) apontando para ele.

1. No Coolify, crie um projeto e, nele, um recurso **Service** → **Docker Compose Empty**.
2. Baixe o `docker-compose.yml` anexado à [Release mais recente](https://github.com/fluxie-tech/fluxie-inbox/releases) e cole o conteúdo no editor do Service.
3. No serviço `app`, informe o domínio (`https://seu.dominio`). Só o `app` recebe domínio. Deixe **Connect to Predefined Network** desligado.
4. Faça o deploy e espere todos os serviços ficarem saudáveis.
5. Abra `https://seu.dominio` e digite o código de instalação (Coolify → Service → Environment → `SERVICE_PASSWORD_SETUP`). Crie o administrador (senha de no mínimo 12 caracteres) e siga os primeiros passos: empresa, segmento e canal.
6. No canal, leia o QR no WhatsApp e confirme que ele fica **Conectado**.

> [!IMPORTANT]
> Use o `docker-compose.yml` da Release, nunca o da `main`: o da `main` aponta para uma versão de desenvolvimento.

> [!WARNING]
> Faça um backup antes de atualizar (**Configuração → Backup → Criar backup agora**). O botão **Atualizar** de **Configuração → Sistema** já faz um backup antes de aplicar a versão nova.

O passo a passo completo, com atualização, backup, Google Contatos e diagnóstico, está na [documentação](https://fluxie-tech.github.io/fluxie-inbox/instalar/).

## Para devs

### Stack

| Camada | Tecnologia |
|---|---|
| Backend | PHP 8.5, Laravel 13, Livewire 4, Fortify |
| Interface | Blade, Livewire, Flux, Tailwind CSS 4 |
| Tempo real | Laravel Reverb |
| Banco | PostgreSQL 18 |
| Cache e filas | Redis 8 (`predis` no Windows, `phpredis` no Linux) |
| WhatsApp | WAHA self-hosted, engine GOWS |
| Build | Vite+ (`vite-plus`), Node 26 |
| Qualidade | PHPUnit 12, Larastan 3, Pint, PHPMD |

### Como as peças se falam

```mermaid
flowchart LR
    W["WAHA<br/>(WhatsApp)"] -->|"POST /webhooks/waha"| A["app Laravel"]
    A -->|"enfileira"| Q[("Redis<br/>filas: inbound, outbound, bot,<br/>realtime, media, history, google")]
    Q --> K["workers"]
    K --> P[("PostgreSQL")]
    K -->|"eventos"| R["Reverb"]
    R -->|"tempo real"| U["Painel Livewire"]
    U -->|"resposta do atendente"| Q
    K -->|"envio (fila outbound)"| W
```

O webhook só valida a assinatura e enfileira; os workers fazem o resto. Os sete processos de fila ficam num container só (`docker/worker.sh`), um por tipo de trabalho, para um lento não segurar os outros.

### Rodando localmente

Requisitos: PHP 8.5 com `pdo_pgsql`, `pgsql`, `mbstring`, `intl`, `zip` e `gd`; Composer 2; Node 26; Docker (para PostgreSQL e Redis).

```powershell
docker compose up -d
composer setup
php artisan db:seed
npm run dev
php artisan serve
php artisan queue:work --queue=outbound,inbound,realtime,default,google,history,media,bot
```

- A aplicação fica em `http://localhost:8000`. Atalhos: `composer dev` (roda `php artisan dev`) e `composer test:fast` (suíte em paralelo).
- O `queue:work` é necessário: os eventos do WhatsApp entram na fila do Redis antes de serem processados. Localmente, um worker só atende todas as filas.
- O `composer setup` instala dependências, cria o `.env`, gera a `APP_KEY`, roda as migrações e compila os assets. Os containers do `compose.yaml` criam `fluxie` e `fluxie_test`; `DB_USERNAME=fluxie` e `DB_PASSWORD=secret` já vêm no `.env.example`.
- O `db:seed` cria os cinco setores, marca a instalação como concluída (localmente não há tela de instalação nem primeiros passos) e, se `ADMIN_EMAIL` e `ADMIN_PASSWORD` estiverem no `.env`, cria o administrador inicial. Outros usuários: `php artisan app:create-user email@exemplo.com.br "Nome" --role=atendente`.

### Régua de qualidade

A régua completa, com o porquê de cada regra, está no [`CONSTRAINTS.md`](CONSTRAINTS.md). Rode `composer check:task` antes de abrir uma PR; o CI roda tudo.

| Dimensão | Regra |
|---|---|
| Estilo | Pint sem diferença |
| Tipos | PHPStan (Larastan) no nível `max`, com regras de camada (PHPat) |
| Complexidade | PHPMD com o `phpmd.xml` do projeto |
| Testes | Suíte toda verde; testes JS verdes |
| Cobertura | 100 % de linhas, ramos e mutação no `app/` inteiro (medido em 20/12/2026, [run 50615441670](https://github.com/fluxie-tech/fluxie-inbox/actions/runs/50615441670)) |
| Segredos | Nenhum achado no gitleaks, no histórico todo |
| Dependências | Nada com aviso conhecido; imagem sem falha crítica ou alta com correção publicada |
| Migrations | Nenhuma destrutiva nova (apagar, renomear, mudar tipo) |
| Piso | Sem supressão nova, sem teste pulado ou apagado, sem segredo no código |

## Roadmap

- **IA depois da v1:** ainda não existe no código. O mapa de onde ela encaixa está em [`docs/automacao-e-ia.md`](docs/automacao-e-ia.md).
- **Templates de Automação para outros segmentos:** hoje só existe o template Distribuidora.

## Comunidade e contribuição

Bug ou sugestão: abra uma [issue](https://github.com/fluxie-tech/fluxie-inbox/issues/new/choose) pelos formulários. Para contribuir com código, leia o [CONTRIBUTING.md](CONTRIBUTING.md) e o [Código de Conduta](CODE_OF_CONDUCT.md). Mudança grande é melhor combinada antes, na issue.

## Segurança

Reporte vulnerabilidade em privado, pelo [aviso privado do GitHub](https://github.com/fluxie-tech/fluxie-inbox/security/advisories/new), e não em issue pública. Detalhes, versões com suporte e o que o sistema já protege estão no [SECURITY.md](SECURITY.md).

## Contribuidores

<a href="https://github.com/fluxie-tech/fluxie-inbox/graphs/contributors">
  <img src="https://contrib.rocks/image?repo=fluxie-tech/fluxie-inbox" alt="Pessoas que contribuíram com o Fluxie Inbox">
</a>

## Histórico de estrelas

<a href="https://star-history.com/#fluxie-tech/fluxie-inbox&amp;Date">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="https://api.star-history.com/svg?repos=fluxie-tech/fluxie-inbox&amp;type=Date&amp;theme=dark">
    <img src="https://api.star-history.com/svg?repos=fluxie-tech/fluxie-inbox&amp;type=Date" alt="Gráfico do histórico de estrelas do Fluxie Inbox" width="600">
  </picture>
</a>

## Licença

MIT. Veja [LICENSE](LICENSE).
