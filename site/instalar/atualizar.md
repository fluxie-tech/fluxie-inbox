# Atualizar

Há dois jeitos de atualizar: pelo próprio app (o recomendado) ou à mão no Coolify.

![Tela Configuração, Sistema, com a versão instalada e o botão de atualizar](/imagens/sistema-claro.webp)

## Pelo app

Vale para instalação de Release rodando como Service do Coolify. Versões de desenvolvimento não mostram o botão.

### Criar o token do Coolify (uma vez só)

1. Confira que o acesso à API está ligado nas configurações do Coolify e que você é administrador ou dono do time.
2. No Coolify, vá em **Keys & Tokens → API Tokens → Create New Token** com estas permissões:

   | Permissão | Para quê |
   |---|---|
   | `read` | Ler o Service |
   | `read:sensitive` | Ler o compose e as variáveis |
   | `write` | Gravar o compose e `FLUXIE_VERSION` |
   | `deploy` | Reiniciar o Service |

   ::: danger Nunca `root` nem `delete`
   Dê só as quatro permissões da tabela.
   :::
3. Copie o token: ele aparece uma vez só.
4. No painel, abra **Configuração → Sistema → Conexão com o Coolify**, informe a URL do Coolify, cole o token, salve e use **Testar conexão**. O teste confere as permissões sem reiniciar nada, e cada falha aparece em português.

::: warning O token vale para o time inteiro
Ele alcança todos os recursos daquele time do Coolify. Se o Coolify tem outros projetos, crie um time só para o Fluxie.
:::

### Aviso de versão nova

Uma consulta diária às 07:40 mostra a versão disponível, com o botão **Ver novidades**, e avisa os administradores no sino uma vez por versão. Dá para ligar ou desligar essa consulta na mesma tela, e **Consultar agora** força uma checagem.

### Atualizar

1. Clique em **Atualizar para X.Y.Z**, digite `ATUALIZAR` e confirme.
2. O sistema confere o token, a imagem da versão nova e o compose da Release.
3. Faz um **backup automático** antes, com a versão no nome do arquivo.
4. Grava o compose e a versão nova no Service e reinicia. O sistema fica fora do ar por 1 a 2 minutos.
5. Se o reinício falhar, ou a versão nova não subir em 10 minutos, o app devolve sozinho o compose e a versão anteriores.
6. Os administradores recebem um alerta no sino ao final, qualquer que seja o resultado.

Se a versão nova subir mas não confirmar em 60 minutos (por exemplo, por uma migração quebrada), a atualização fica como "falhou": siga o [rollback](#rollback).

## À mão

1. Faça um backup: **Configuração → Backup do banco → Fazer backup agora** (veja [Backup e restauração](/instalar/backup)).
2. Leia as notas da nova Release.
3. No editor do Service, cole o `docker-compose.yml` da Release nova e, nas variáveis, troque `FLUXIE_VERSION` para a versão nova (por exemplo `0.2.0`). Os dois juntos.

   ::: warning Compose e versão andam juntos
   Depois que o botão gravou `FLUXIE_VERSION`, colar só o compose não troca a imagem: a variável vence o padrão do arquivo.
   :::
4. Use **Pull Latest Images & Restart**. O `app` roda as migrações ao subir.

Quem **não ligou o Coolify ao app** precisa colar o compose da Release à mão a cada versão, porque o Coolify não aplica sozinho ao compose já instalado as variáveis novas.

## Rollback

Quando a versão nova não sobe ou a atualização ficou como "falhou":

1. No Coolify, volte o compose da versão anterior (o `docker-compose.yml` da Release dela) e `FLUXIE_VERSION` para a versão anterior, e reinicie.
2. No painel, em **Configuração → Backup do banco**, restaure o backup feito logo antes de atualizar (o que traz a versão anterior no nome).

Backup de versão mais velha restaura em versão mais nova, porque a restauração roda as migrações. O contrário é recusado, com a mensagem para atualizar o sistema antes de restaurar.
