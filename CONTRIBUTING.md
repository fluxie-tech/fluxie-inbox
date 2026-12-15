# Como contribuir com o Fluxie Inbox

Obrigado por querer ajudar. Antes de começar, leia o [Código de Conduta](CODE_OF_CONDUCT.md). Vulnerabilidade de segurança não vai em issue pública: siga o [SECURITY.md](SECURITY.md).

Para bug ou sugestão, abra uma issue pelos formulários do repositório. Mudança grande ou que mexe no comportamento da Fila, da Automação ou do SLA: converse antes na issue, para não gastar tempo com algo que não vai entrar.

## Preparar o ambiente

Requisitos: PHP 8.5 com `pdo_pgsql`, `pgsql`, `mbstring`, `intl`, `zip` e `gd`; Composer 2; Node 26; Docker (para PostgreSQL e Redis).

```powershell
docker compose up -d
composer setup
php artisan db:seed
npm run dev
php artisan serve
php artisan queue:work --queue=outbound,inbound,realtime,default,google,history,media,bot
```

- A aplicação fica em `http://localhost:8000`.
- O `queue:work` é necessário para o webhook do WhatsApp: os eventos passam pela fila do Redis antes de serem processados.
- `composer setup` cria o `.env`, gera a `APP_KEY`, roda as migrações e compila os assets.
- `db:seed` cria os setores e, se `ADMIN_EMAIL` e `ADMIN_PASSWORD` estiverem no `.env`, o administrador inicial.
- Atalhos: `composer dev` e `composer test:fast` (suíte em paralelo).

O README tem a visão geral do projeto e a instalação no Coolify.

## Antes de abrir a PR

Rode `composer check:task` e só abra a PR com ele passando. Ele é a checagem de fim de tarefa do projeto; o CI roda a régua completa.

## Convenções

- **Português.** Interface, commits, PRs e documentação são em português do Brasil. Os termos de tela seguem o `PRODUCT.md` (Automação, Fila, protocolo, setor, etiqueta, resposta rápida, nota privada). No código, os nomes seguem o que já existe (por exemplo, `bot`).
- **Conventional Commits.** Use os tipos do histórico: `feat:`, `fix:`, `perf:`, `refactor:`, `test:`, `docs:`, `ci:`, `chore:`. Exemplo: `fix: {{proximo_horario}} mostra a data em recesso longo`.
- **CI verde.** A PR só entra na `main` com o CI verde. A `main` é a base da imagem de release.
- **Não enfraqueça o `CONSTRAINTS.md`.** Não baixe limite, não crie supressão para silenciar checagem e não apague teste para passar. Se uma régua parece errada, abra uma issue para discutir a mudança dela.
- **Migration em duas etapas.** Uma migration que remove ou renomeia coluna ou tabela em uso se divide: primeiro expande (adiciona o novo), depois contrai numa versão seguinte.
- **Dados.** Nada de dado real de cliente, telefone ou e-mail em código, teste, issue, print ou documentação. Use dados fictícios.

<!-- revisar depois da leva de capturas -->
## Refazer as capturas de tela

As capturas do README e do site saem de uma instalação de desenvolvimento com dados fictícios. Este é o método, em esboço:

1. **Banco zerado.** Em ambiente local, rode `php artisan migrate:fresh --seed --seeder=ApresentacaoSeeder`. O comando apaga o banco local; o seeder recusa qualquer ambiente que não seja `local` ou `testing`.
2. **Aplicação no ar.** `composer dev`, com o worker e o Reverb rodando.
3. **WhatsApp de mentira.** Um script Node pequeno, fora do repositório, responde a sessão do WAHA, devolve um QR qualquer e aceita o envio com sucesso. A mensagem que chega é um `POST /webhooks/waha` local, assinado com o segredo do `.env` (HMAC SHA-512).
4. **Viewport pelo DevTools do Chrome.** Desktop em 1440×900 e celular em 390×844, ambos com fator de pixel 2 e sem barra de navegador.
5. **Temas.** Telas do desktop em claro e em escuro. O celular só em claro.
6. **Nomes e pasta.** Tudo em `site/public/imagens/`: `<tela>-claro.webp`, `<tela>-escuro.webp`, `<tela>-celular.webp` e `fluxo-principal.gif` (10 a 15 segundos).
7. **Orçamento de peso.** Cada captura até 400 KB; o GIF abaixo de 5 MB; a pasta inteira abaixo de 15 MB.
8. **Revisão.** Confira que nenhuma imagem mostra nome, telefone ou mensagem real antes de commitar.
