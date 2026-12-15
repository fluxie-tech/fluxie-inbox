# Spec: README de vitrine e site de documentação (V1)

Status: implementada (PR #248 e #250, 15/12/2026). Pendências no fim.
Origem: pedido de 15/12/2026 (`docs/prompt-readme-e-site.md`, não versionado). A intenção confirmada lá não se reabre aqui.

## Objetivo

Dar ao Fluxie Inbox (`fluxie-tech/fluxie-inbox`, MIT) a apresentação de um projeto self-hosted maduro, em português do Brasil:

- **PR 1:** README de vitrine, banner, capturas e GIF, arquivos de comunidade e configuração do repositório no GitHub.
- **PR 2:** site VitePress em `site/`, publicado no GitHub Pages (`https://fluxie-tech.github.io/fluxie-inbox/`) por Action.

Público, com o mesmo peso: quem instala (dono de PME, técnico ou integrador com Coolify) e devs da comunidade. O topo vende o produto; a parte
técnica vem depois e é forte. Sucesso: quem chega pela busca entende em 10 segundos o que é, vê o produto funcionando antes de rolar até a
instalação, e quem instala acha o caminho sem abrir o `docs/` interno.

## Premissas (corrija agora ou sigo com elas)

1. Branch `docs/readme-e-site` a partir da `origin/main` (a `chore/recomeco-config` já entrou pelo #245). As duas PRs saem dela em sequência:
   a PR 2 abre depois do merge da PR 1, numa branch nova.
2. Empresa fictícia das capturas: **Casa Norte Distribuidora** (distribuidora de materiais, segmento do template de Automação).
3. As capturas são de um app local (`php artisan serve`, worker, Reverb) com banco zerado e o `ApresentacaoSeeder`. O WhatsApp não é real
   (ver "Capturas que dependem do WAHA").
4. O README cita o uso real só como "em produção com número real desde 27/11/2026", sem o nome do cliente.
5. As capturas são em WebP, tiradas pelo próprio Chrome (DevTools MCP, `take_screenshot` com `format: webp`): nenhuma ferramenta nova.
   O PNG fica só para a imagem social.

## Pasta única das imagens

`site/public/imagens/`, criada na PR 1.

- O README aponta por caminho relativo (`site/public/imagens/fila-claro.webp`).
- O VitePress serve `site/public/` na raiz do site; as páginas usam `/imagens/fila-claro.webp` (o `base` é aplicado pelo VitePress;
  **confirmar no passo 2** com a documentação).
- Nenhuma cópia: o `docs.yml` só faz o build de `site/`.
- `.dockerignore` ganha `site`, para as imagens não entrarem na imagem de release.

Nomes: `<tela>-claro.webp`, `<tela>-escuro.webp`, `<tela>-celular.webp`, `fluxo-principal.gif`, `banner-claro.svg`, `banner-escuro.svg`,
`social.png`. Orçamento: cada captura até 400 KB, GIF abaixo de 5 MB, pasta inteira abaixo de 15 MB.

## Telas a capturar (leva única)

Desktop em 1440×900 com fator de pixel 2 e sem barra de navegador (viewport emulado pelo DevTools); celular em 390×844 com fator 2.
"C/E" = claro e escuro.

| # | Tela | Rota | Versões | Usada em |
|---|---|---|---|---|
| 1 | Fila com conversa aberta (captura principal) | `/inbox` | C/E | README topo, site início |
| 2 | Editor visual da Automação (template Distribuidora publicado) | `/automacao/{id}` | C/E | README galeria, manual supervisor |
| 3 | Relatórios (30 dias, 1ª resposta e SLA) | `/relatorios` | C/E | README galeria, manual supervisor |
| 4 | Equipe e SLA (quem está atrasado) | `/equipe` | C/E | README galeria (`<details>`), manual supervisor |
| 5 | Auditoria | `/auditoria` | C/E | README galeria, manual supervisor |
| 6 | Canal com QR | `/configuracoes/canais` | C/E | README galeria (`<details>`), site canal e QR |
| 7 | Backup | `/configuracoes/backups` | C/E | README galeria (`<details>`), site backup |
| 8 | Inbox no celular: Fila e conversa | `/inbox` | 2 celular (claro) | README galeria, manual atendente |
| 9 | Transferência (diálogo aberto) | `/inbox` | C | manual atendente |
| 10 | Nota privada e resposta rápida na conversa | `/inbox` | C | manual atendente |
| 11 | Etiquetas e respostas rápidas | `/configuracoes/etiquetas`, `/configuracoes/respostas-rapidas` | C | manual supervisor |
| 12 | Setores, horário, usuários, empresa | `/configuracoes/...` | C | manual administrador |
| 13 | Sistema (atualização pelo app) | `/configuracoes/sistema` | C | site atualizar |
| 14 | Código de instalação e primeiros passos | `/instalar`, `/primeiros-passos` | C | site instalar |
| 15 | GIF do fluxo principal, 10 a 15 s: a mensagem chega na Fila, o atendente pega, responde e encerra | `/inbox` | C | README topo |

As telas 9 a 14 são do site, mas entram na mesma leva da PR 1 para não haver segunda rodada com outra versão do app.

### Capturas que dependem do WAHA

Não há WAHA local (`compose.yaml` só tem PostgreSQL e Redis), e três momentos dependem dele: o QR (`ChannelLink::qr` pede ao WAHA), a
mensagem que chega no GIF (webhook) e a resposta que sai (envio). Proposta: um **WAHA de mentira** só para a sessão de captura, um script
Node de poucas linhas fora do repositório que responde a sessão, o QR (de um texto qualquer) e o envio com sucesso. A mensagem que chega é
um `POST /webhooks/waha` local com o segredo do `.env`. O CONTRIBUTING descreve o método; o script não vira comando mantido (fora do
escopo). Decidido pelo dono em 15/12.

## Seeder de apresentação

`database/seeders/ApresentacaoSeeder.php`, com `SoRodaEmAmbienteDeTeste` (só `local`/`testing`). Roda em banco zerado:
`php artisan migrate:fresh --seed --seeder=ApresentacaoSeeder`.

- Reaproveita `SectorSeeder`, `TagSeeder`, `DefaultWorkflowSeeder` e as factories. **Não** chama nada de `Cenarios/`; pode copiar a técnica
  deles (inserção em lote com datas no passado, como o `RelatoriosDoMes`).
- Determinístico: listas fixas de nomes e textos, sem Faker aleatório. Datas relativas a `now()`, para o SLA estourado continuar estourado na
  hora da captura.
- Usuários próprios (`@demo.local`, senha em constante da classe): 1 administrador, 1 supervisora, 4 atendentes, sem foto.
- Empresa "Casa Norte Distribuidora", canal "WhatsApp Vendas" conectado, expediente seg–sex 8h–18h e sáb 8h–12h.
- Uns 40 contatos com nomes brasileiros comuns e telefones fictícios (faixa `+55 11 90000-0xxx`), alguns com empresa no cartão.
- Conversas naturais de distribuidora: cotação, prazo de entrega, segunda via de boleto, troca de produto, pedido parado na transportadora.
- Fila: 14 esperando em 3 setores (Vendas, Financeiro, SAC), espera de 1 a 40 min, **2 com SLA estourado** e 3 perto do limite; 6 em
  atendimento; 2 na Automação; etiquetas e uma nota privada.
- Relatórios: 30 dias com números redondos e verossímeis (por volta de 25 atendimentos por dia útil, 1ª resposta média de uns 4 min,
  90 % dentro do SLA).
- Auditoria: umas 40 entradas da última semana (entrada, transferência, etiqueta, publicação da Automação, mudança de horário), gravadas
  pelo mesmo caminho do `Auditor`.
- Automação: template Distribuidora publicado.
- Backup: dois ou três arquivos na lista, de preferência gerados pela própria tela na hora da captura.

**Fotos:** ninguém tem foto (decisão do dono, 15/12). A foto de contato só aparece se vier do CDN do WhatsApp (`ContactPhotoProxy::fromWhatsAppCdn`,
proteção contra SSRF); contatos e equipe aparecem com o monograma do app.

## Esqueleto do README (PR 1)

1. **Banner** centralizado: `<picture>` com `banner-escuro.svg` em `prefers-color-scheme: dark` e `banner-claro.svg` no `<img>`, com `alt`.
   SVG com nome e slogan, texto em Onest **convertido em curvas** (o GitHub mostra SVG como imagem, sem fonte da web), cores do `DESIGN.md`
   (`accent #1763D1`/`#6FA8FF`, `ink #0F1B2D`/`#EEF3FA`, fundo `canvas #F4F7FB`/`canvas-dark #0D131D`), o ícone "Balão com fila", sem
   gradiente nem verde do WhatsApp. Contraste do texto de pelo menos 4,5:1 nos dois temas.
2. **Slogan** de uma linha em `<h3>` (proposta: "Atendimento por WhatsApp no seu servidor, sem ninguém esquecido na fila.").
3. **Linha de links:** Instalação · Novidades · Reportar problema (Documentação entra na PR 2).
4. **Badges** shields.io, todos `style=flat`: release (`github/v/release`), testes (`github/actions/workflow/status`, `tests.yml`, `main`),
   licença (`github/license`), PHP 8.5 e Laravel 13 (lidos do `composer.json`; badge dinâmico se o shields.io tiver fonte, senão estático com
   link para o `composer.json`). Sem badge de cobertura: não há fonte pública.
5. **Captura principal** (tela 1, `<picture>` claro/escuro) e **GIF** (tela 15).
6. **Por que o Fluxie Inbox:** quatro pontos do posicionamento: dados na casa; WhatsApp sem custo por conversa da Meta; feito para
   atendente leigo; controle do supervisor. Fecha com "em produção com número real desde 27/11/2026".
7. **Recursos por papel:** atendente, supervisor, administrador, com um emoji discreto no título de cada grupo, e os termos do `PRODUCT.md`.
8. **Galeria:** Automação, Relatórios, Auditoria e celular abertos; Equipe e SLA, Canal com QR e Backup em `<details>`. Cada uma com
   `<picture>` e `alt` descritivo.
9. **Instalação rápida (Coolify):** os 6 passos atuais resumidos; `> [!IMPORTANT]` "use o `docker-compose.yml` da Release, nunca o da
   `main`"; `> [!WARNING]` "faça backup antes de atualizar"; link para o guia completo (`docs/deploy.md` na PR 1, site na PR 2).
10. **Para devs:** stack em tabela; diagrama Mermaid (webhook do WAHA → filas do Redis → workers → Reverb → painel, com PostgreSQL); rodar
    localmente (o bloco atual); régua de qualidade condensada do `CONSTRAINTS.md` (o README atual está velho: cita 83,8 %; o medido é 97,3 %).
11. **Roadmap:** só o que está em aberto no `PRODUCT.md`: IA depois da v1 e templates de Automação para outros segmentos.
12. **Comunidade e contribuição** (CONTRIBUTING, CODE_OF_CONDUCT, issues), **Segurança** (SECURITY.md), **Contribuidores** (contrib.rocks),
    **Histórico de estrelas** (star-history com `<picture>` e `theme=dark`), **Licença** (MIT).

Hierarquia: um único `h1` implícito no banner (o `alt` do banner é o nome); seções em `h2`, grupos em `h3`.

## Arquivos de comunidade (PR 1)

- `CONTRIBUTING.md`: ambiente local, `composer check:task`, convenções (português, Conventional Commits, PR com CI verde) e **como refazer as
  capturas à mão** (seeder, viewport, WAHA de mentira, GIF, nomes e orçamento).
- `SECURITY.md`: como reportar (aviso privado de segurança do GitHub), versões com suporte (a última Release estável) e o resumo público de
  `docs/security.md`. Ficam de fora: a rodada do ZAP no beta, "Decisões em aberto" e "Variáveis de produção" (internos até revisão).
- `CODE_OF_CONDUCT.md`: Contributor Covenant 2.1 em pt-BR; denúncias pelo aviso privado do GitHub (o mesmo canal da segurança).
- `.github/ISSUE_TEMPLATE/bug.yml` e `sugestao.yml` (formulário YAML, com versão, ambiente e passos) e `config.yml` (sem issue em branco;
  links para a segurança e para a documentação).
- `.github/pull_request_template.md`: o que muda, como testar, `composer check:task` e se mexe em migration.

## Configuração do GitHub (depois de confirmar)

- `gh repo edit`: descrição de uma linha ("Central de atendimento por WhatsApp, self-hosted: fila por setor, Automação sem código, SLA e
  auditoria."), tópicos (`whatsapp`, `helpdesk`, `customer-support`, `atendimento`, `self-hosted`, `laravel`, `livewire`, `waha`,
  `coolify`, `open-source`, a ajustar após pesquisa) e homepage (na PR 2).
- Aviso privado de vulnerabilidade ligado, se ainda não estiver (o `SECURITY.md` depende dele).
- Imagem social: passo manual do dono (Settings → General → Social preview → enviar `site/public/imagens/social.png`, 1280×640).

## Site (PR 2)

```
site/
  package.json, package-lock.json   próprios; sem herdar o override de vite da raiz
  .vitepress/config.mts             base '/fluxie-inbox/', lang pt-BR, busca local traduzida, nav e sidebar
  .vitepress/theme/index.ts, style.css   cores do DESIGN.md nos dois temas (--vp-c-brand-*)
  index.md                          início: hero com a captura principal, por quê, recursos
  instalar/index.md                 Coolify passo a passo
  instalar/primeiros-passos.md      código de instalação, administrador, empresa, segmento
  instalar/canal.md                 canal e QR
  instalar/atualizar.md             atualização pelo app (token do Coolify) e à mão, rollback
  instalar/backup.md                backup e restauração pela tela, plano B
  instalar/google-contatos.md
  instalar/diagnostico.md
  manual/atendente.md               Fila, tickets, transferência, notas privadas, respostas rápidas
  manual/supervisor.md              SLA e Equipe, redistribuição, etiquetas, Automação, Relatórios, Auditoria
  manual/administrador.md           setores, horário, usuários, empresa
  novidades.md + novidades.data.ts  Releases do GitHub lidas no build
  public/imagens/                   a pasta única
```

- Texto reescrito para leitor externo a partir de `docs/deploy.md` (seções 1, 2, 3 e 5) e `docs/backup-e-restauracao.md` (sem "Para nós",
  sem URL do staging, sem "Primeiro backup no staging"). O VitePress só lê `site/`: nada de `docs/` entra no build.
- **Novidades:** data loader que lê `GET /repos/fluxie-tech/fluxie-inbox/releases` com o `GITHUB_TOKEN` do workflow e lista só as estáveis
  (sem `-rc.N`), com o corpo em Markdown. Sem token (build local), segue com aviso e lista vazia.
- **`.github/workflows/docs.yml`:** gatilhos `push` na `main` com `paths: site/**`, `release: published` (pula pré-release) e
  `workflow_dispatch`; jobs build e deploy no modelo oficial do VitePress (`configure-pages`, `upload-pages-artifact`, `deploy-pages`,
  `permissions: pages: write, id-token: write`); passa no `actionlint`. PR que mexe em `site/**` roda só o build.
- `dependabot.yml` ganha `npm` em `/site`; o job `audit` do `tests.yml` audita também `site/package-lock.json`.
- README: link Documentação na linha de links e "guia completo" apontando para o site.

## Comandos

```
Capturas:      php artisan migrate:fresh --seed --seeder=ApresentacaoSeeder ; composer dev
Teste seeder:  php artisan test tests/Feature/Seeders/ApresentacaoSeederTest.php
Fim de tarefa: composer check:task
Site:          npm --prefix site ci ; npm --prefix site run docs:dev | docs:build | docs:preview
Workflow:      actionlint .github/workflows/docs.yml
```

## Testes

`tests/Feature/Seeders/ApresentacaoSeederTest.php`, escrito antes do seeder:

- recusa em `production` (padrão `detectEnvironment` do `AmbienteDeTesteSeederTest`) sem gravar nada;
- roda em `testing` e cria o que cada tela pede: fila com 14 esperando em 3 setores e 2 com SLA estourado; tickets em atendimento e na
  Automação; nota privada; Automação publicada; 30 dias de tickets encerrados; entradas de auditoria;
- nenhum contato ou usuário com dado de `Cenarios/` (e-mails `@teste.local`).

O resto da PR 1 e da PR 2 é texto e configuração: verificado por script de links, build do VitePress (que já falha em link interno quebrado),
`actionlint` e conferência visual nos dois temas.

## Limites

- **Sempre:** termos do `PRODUCT.md`; `alt` em toda imagem; `composer check:task` antes de cada PR; commits e PRs em português.
- **Perguntar antes:** `gh repo edit`; ligar o Pages e o aviso privado de vulnerabilidade; instalar ferramenta além das já liberadas
  (ffmpeg e gifski pelo winget, opentype.js por `npx` só na máquina); mudar o `tests.yml` além do audit do `site/`.
- **Nunca:** nome do cliente; dado real em imagem; as `Captura de tela 2026-11-*.png` da raiz; número, depoimento ou preço inventado; release
  ou deploy; mudar tela, rota ou comportamento do app; afrouxar o `CONSTRAINTS.md`.

## Critérios de aceite

### PR 1

- [ ] Banner, captura principal e GIF aparecem antes da Instalação; nos dois temas do GitHub o banner e as capturas certos aparecem.
- [ ] Galeria com no mínimo Fila e conversa, Automação, Relatórios e SLA, Auditoria, Canal com QR, Backup e Inbox no celular, em claro e
      escuro (o celular só em claro), com `alt` descritivo.
- [ ] Toda imagem vem do `ApresentacaoSeeder`; nenhuma usa as capturas da raiz.
- [ ] Busca por "Dimetal" (e por e-mail ou telefone real) em README, arquivos de comunidade, `alt` e `site/` não acha nada.
- [ ] Todo número do README tem fonte no repositório (`CONSTRAINTS.md`, `composer.json`, Releases).
- [ ] Todos os links e badges respondem 200, verificados por script.
- [ ] Contraste do banner de pelo menos 4,5:1 nos dois temas; `social.png` em 1280×640.
- [ ] Hierarquia de títulos sem salto.
- [ ] `ApresentacaoSeederTest` verde; seeder recusa fora de `local`/`testing`.
- [ ] Arquivos de comunidade presentes; os formulários de issue aparecem no GitHub.
- [ ] `.dockerignore` exclui `site`.
- [ ] CI verde, `composer check:task` passa, `CONSTRAINTS.md` intocado.

### PR 2

- [ ] Site publicado em `https://fluxie-tech.github.io/fluxie-inbox/` pelo `docs.yml`, que passa no `actionlint`.
- [ ] Busca local funciona com termos em português e a interface dela está em pt-BR.
- [ ] Novidades lista as Releases estáveis sem cópia à mão.
- [ ] O build não tem nenhum arquivo de `docs/`, nem as palavras "staging" ou "Para nós".
- [ ] Imagens servidas de `site/public/imagens/`, sem cópia.
- [ ] Temas claro e escuro com as cores do `DESIGN.md`.
- [ ] `site/` no Dependabot e no audit de npm do CI.
- [ ] README com o link Documentação; homepage do repositório aponta para o site.
- [ ] CI verde, `composer check:task` passa.

### Relatório final

Links das duas PRs, lista das imagens geradas, passo manual da imagem social e o que ficou de fora.

## Fora do escopo (adiado)

- Versão em inglês.
- Comando ou workflow de captura (a leva é única; o método fica no CONTRIBUTING).
- Domínio próprio.
- Documentação para devs no site (a parte técnica fica no README e no CONTRIBUTING).
- Marca nova além do banner.
- Mudanças no app, inclusive para foto fictícia de contato.
- Tirar o `site/` da suíte do CI na PR (o `only-docs.sh` trata `site/` como código, então a suíte roda; ajustar é outra decisão).
- Apagar as `Captura de tela 2026-11-*.png` da raiz.

## Decisões do dono (15/12/2026)

1. **Fotos:** só monogramas, em contatos e na equipe.
2. **WhatsApp nas capturas:** WAHA de mentira, fora do repositório.
3. **Código de Conduta:** denúncias pelo aviso privado do GitHub.
4. **Ferramentas liberadas:** ffmpeg e gifski pelo winget; opentype.js por `npx`, só na máquina.

Nenhuma pergunta em aberto.

## Pendências (15/12/2026)

Decisão do dono: ficam anotadas aqui, sem nova rodada agora.

- **Capturas:** `auditoria-*` mostra ações da própria sessão de captura (IP 127.0.0.1, três backups seguidos); `automacao-*` está
  cortada à direita (com o fluxo inteiro o texto dos blocos fica ilegível); `sistema-claro` mostra uma versão de desenvolvimento, sem o
  botão Atualizar. Refazer na próxima leva.
- **Captura automatizada:** comando ou workflow que refaça a leva (fora do escopo da V1; hoje o método está no `CONTRIBUTING.md`).
- **Seeder:** o limite de sábado (último atendimento até 12h) do `ApresentacaoSeeder` não tem teste.
- **Site:** a publicação disparada por Release (`disparar-na-main` no `docs.yml`) só roda na próxima Release estável; conferir que a página
  Novidades atualiza. O `docs:dev` com o vite 6.4.6 forçado por `overrides` não foi testado (só o build).
- **Imagem social:** envio manual pelo dono em Settings → General → Social preview (`site/public/imagens/social.png`).
- **Senha vazada:** registrada em `docs/security.md`, Decisões em aberto.
