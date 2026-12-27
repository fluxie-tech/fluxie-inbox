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
- Testes de navegador: `npx playwright install chromium` (uma vez) e `npx playwright test`. Apagam e semeiam o banco `fluxie_test`, não enviam mensagem e usam o `npm run build`: feche o `npm run dev` antes. Só cobrem os caminhos essenciais; regra e caso de erro ficam nos testes PHP.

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

## Refazer as capturas de tela

As capturas do README e do site saem de uma instalação local com dados fictícios: a empresa é a "Casa Norte Distribuidora", e nenhum dado real pode aparecer em tela, nome de arquivo ou código. Siga os passos na ordem.

### Preparar

1. **Banco zerado e seeder logo antes de capturar.** O SLA estoura com o tempo (ao semear, já saem 2 conversas estouradas), então semeie no dia da captura. O comando apaga o banco local:

   ```
   php artisan migrate:fresh --seed --seeder=ApresentacaoSeeder
   ```

2. **Variáveis.** Todo comando `artisan` desta seção leva `WAHA_URL=http://127.0.0.1:3999 WAHA_API_KEY=demo`. Se o `.env` local apontar para outro banco, leva também `DB_DATABASE=fluxie DB_USERNAME=fluxie DB_PASSWORD=secret`. Exemplo em bash (no PowerShell, defina antes com `$env:NOME = 'valor'`):

   ```
   WAHA_URL=http://127.0.0.1:3999 WAHA_API_KEY=demo php artisan migrate:fresh --seed --seeder=ApresentacaoSeeder
   ```

3. **Assets.** Se existir `public/hot` e o Vite não estiver rodando, mova o arquivo para fora da pasta e devolva-o no fim. Depois rode `npm run build`.

4. **Logins.** Os usuários são `<chave>@demo.local`, com a senha da constante `SENHA` em `database/seeders/ApresentacaoSeeder.php`. Os que as telas usam: `admin` (Ricardo Moreira), `supervisora` (Patrícia Souza) e `camila` (Camila Ferreira).

### Subir o ambiente

5. Deixe estes processos rodando, cada um no seu terminal:

   ```
   node waha-falso.mjs
   php artisan serve --host=127.0.0.1 --port=8000
   php artisan queue:work --queue=outbound,inbound,realtime,default,google,history,media,bot
   php artisan reverb:start
   ```

   O `waha-falso.mjs` fica fora do repositório. Ele está no bloco abaixo.

6. O SLA não roda sozinho, porque não há scheduler local. Quando precisar, rode `php artisan app:check-sla`.

7. Backup: `php artisan app:backup-database` gera o backup "diário"; os manuais saem pelo botão na tela. Sem cliente PostgreSQL no Windows, `pg_dump` e `pg_restore` podem ser chamados por `docker exec` no container do PostgreSQL.

### Capturar

8. **Navegador.** Use o Chrome com DevTools. Desktop: viewport 1440×900 com fator de pixel 2. Celular: viewport 390×844 com fator 2, emulação de mobile e toque. Tema escuro: no DevTools, emule `colorScheme` como `dark` e defina `localStorage['flux.appearance'] = 'dark'` na página. Antes de cada captura, traga a aba para a frente. Salve como WebP com qualidade perto de 80.

9. **Quem aparece em cada tela.**
   - Fila e captura principal: `admin`, na Fila em "Mais urgente", com a conversa de Marcelo Antunes aberta.
   - Transferência e nota ou resposta rápida: `camila`.
   - Equipe: `supervisora`, com 3 ou 4 sessões abertas em abas isoladas, para que apareçam online.

10. **/instalar e /primeiros-passos.** Use um banco sem administrador (`migrate:fresh` sem `--seed`) e defina `SETUP_CODE=<um código>` no ambiente do `php artisan serve`. Depois das capturas, semeie de novo.

11. **Canal com QR.** Em Canais, adicione um número e clique em Conectar. O WAHA de mentira devolve `SCAN_QR_CODE` para qualquer sessão diferente de `default`.

12. **Automação.** Use "Organizar blocos" e "Centralizar". Se aparecer "Alterações não salvas", clique em Salvar antes de capturar.

### GIF do fluxo principal

13. Formato: 10 a 15 segundos, menos de 5 MB, 1200 px de largura, tema claro. Capture a sequência: a mensagem chega, o atendente abre a conversa, digita em 2 a 3 quadros, envia e encerra com motivo.

14. A mensagem do cliente entra pelo webhook, com o `envia.sh` (bloco abaixo). A Automação precisa receber, com 7 a 8 segundos entre cada uma: "Oi", "1", o CNPJ fictício `11.222.333/0001-81` e a lista de itens. Na última, o ticket cai na Fila de Vendas. Exemplo:

   ```
   bash envia.sh 5511900000098 "Larissa Cordeiro" "Oi"
   ```

   No Windows, o corpo vai por `--data-binary @arquivo`, como o `envia.sh` faz: acento no argumento quebra a assinatura. O segredo do `envia.sh` sai de `php artisan tinker --execute="echo App\Settings\WahaSettings::webhookSecret();"`.

15. Antes de montar o GIF, cada PNG deve estar em rgb24 e com 1200 px de largura, numerado como `0001.png`, `0002.png`... Repita quadros para durar o tempo certo a 10 quadros por segundo. Depois:

   ```
   ffmpeg -framerate 10 -i %04d.png -vf "split[a][b];[a]palettegen=stats_mode=diff:max_colors=128[p];[b][p]paletteuse=dither=bayer:bayer_scale=5:diff_mode=rectangle" -loop 0 fluxo-principal.gif
   ```

### Salvar e revisar

16. Tudo vai para `site/public/imagens/`, com os nomes `<tela>-claro.webp`, `<tela>-escuro.webp` e `<tela>-celular.webp`, mais `fluxo-principal.gif`. O README e o site usam a mesma pasta.

17. Peso: cada captura até 400 KB; o GIF abaixo de 5 MB; a pasta inteira abaixo de 15 MB.

18. Revisão antes de commitar: confira que só aparecem dados do seeder e a "Casa Norte Distribuidora". Nenhuma imagem pode mostrar nome, telefone ou mensagem real.

<details>
<summary>WAHA de mentira (<code>waha-falso.mjs</code>)</summary>

```js
// WAHA de mentira para a sessão de captura: responde só o que app/Services/Waha pede.
import http from 'node:http';
import crypto from 'node:crypto';
const PORT = 3999;
const sessoes = new Map([['default', 'WORKING']]);
const json = (res, status, corpo) => { res.writeHead(status, { 'Content-Type': 'application/json' }); res.end(JSON.stringify(corpo)); };
http.createServer((req, res) => {
  const url = new URL(req.url, 'http://x');
  const p = url.pathname;
  let corpo = '';
  req.on('data', (c) => { corpo += c; });
  req.on('end', () => {
    let m;
    if (req.method === 'POST' && p === '/api/sessions') {
      const nome = JSON.parse(corpo || '{}').name;
      sessoes.set(nome, 'SCAN_QR_CODE');
      return json(res, 201, { name: nome, status: 'SCAN_QR_CODE' });
    }
    if ((m = p.match(/^\/api\/sessions\/([^/]+)$/))) {
      const nome = decodeURIComponent(m[1]);
      if (req.method === 'DELETE') { sessoes.delete(nome); return json(res, 200, {}); }
      if (!sessoes.has(nome)) return json(res, 404, { message: 'Session not found' });
      return json(res, 200, { name: nome, status: sessoes.get(nome) });
    }
    if (p.startsWith('/api/sessions/')) return json(res, 200, {});
    if ((m = p.match(/^\/api\/([^/]+)\/auth\/qr$/))) {
      if (url.searchParams.get('format') === 'raw') return json(res, 200, { value: '2@fluxie-captura-demonstracao,' + crypto.randomBytes(24).toString('base64') });
      return json(res, 404, { message: 'sem imagem' });
    }
    if (p === '/api/sendText') {
      const chatId = JSON.parse(corpo || '{}').chatId ?? 'x@c.us';
      return json(res, 201, { id: 'true_' + chatId + '_' + crypto.randomBytes(8).toString('hex').toUpperCase() });
    }
    return json(res, 200, {});
  });
}).listen(PORT, '127.0.0.1', () => console.log('waha falso em 127.0.0.1:' + PORT));
```

</details>

<details>
<summary><code>envia.sh</code>: manda uma mensagem de cliente pelo webhook</summary>

Uso: `bash envia.sh 5511900000098 "Larissa Cordeiro" "texto"`. Troque `<segredo>` pelo valor do comando do passo 14.

```bash
SECRET='<segredo>'
TEL="$1"; NOME="$2"; TEXTO="$3"
ID=$(date +%s%N | sha256sum | cut -c1-20 | tr a-z A-Z); TS=$(date +%s)
BODY=$(printf '{"id":"evt_%s","event":"message","session":"default","payload":{"id":"false_%s@c.us_%s","from":"%s@c.us","fromMe":false,"body":"%s","timestamp":%s,"hasMedia":false,"notifyName":"%s","_data":{"Info":{"PushName":"%s"}}}}' "$ID" "$TEL" "$ID" "$TEL" "$TEXTO" "$TS" "$NOME" "$NOME")
TMP=$(mktemp); printf '%s' "$BODY" > "$TMP"
SIG=$(openssl dgst -sha512 -hmac "$SECRET" -hex < "$TMP" | sed 's/^.* //')
curl -s -o /dev/null -w "%{http_code}\n" -X POST http://127.0.0.1:8000/webhooks/waha -H 'Content-Type: application/json' -H "X-Webhook-Hmac: $SIG" -H 'X-Webhook-Hmac-Algorithm: sha512' --data-binary @"$TMP"; rm -f "$TMP"
```

</details>
