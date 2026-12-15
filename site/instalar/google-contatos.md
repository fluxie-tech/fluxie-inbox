# Google Contatos

Opcional. Com a integração ligada, os contatos que você edita no Fluxie são copiados para o Google Contatos da empresa. A cópia é só de ida: contato que nunca foi editado não é enviado.

## O que você precisa

A credencial é da própria empresa: crie um cliente OAuth no console do Google (Google Cloud) e preencha nas variáveis do Service, no Coolify:

- `GOOGLE_CLIENT_ID`
- `GOOGLE_CLIENT_SECRET`

Na URL de retorno autorizada do cliente OAuth, use:

```text
https://seu.dominio/configuracoes/google/callback
```

::: tip Domínio
Troque `seu.dominio` pelo domínio em que o Fluxie está instalado.
:::

## Conectar

1. Em **Configuração → Google Contatos**, clique em **Conectar conta Google**.
2. Entre com a conta do Google e aceite o acesso aos contatos.
3. A tela mostra a conta conectada, a última sincronização e quantos contatos foram enviados, estão na fila ou deram erro.

## Novos clientes

A opção **Ligar os novos clientes ao Google Contatos** faz quem chegar pelo WhatsApp com nome e celular entrar na agenda do Google. Se o número já estiver lá, o sistema traz o nome salvo no Google e preenche os campos vazios da ficha.

## Estados e problemas

| Estado | O que fazer |
|---|---|
| Conectado | Nada: está sincronizando. |
| Precisa reconectar | Clique em **Reconectar** e aceite de novo o acesso. Acontece, por exemplo, quando faltam permissões na conta. |

**Desconectar** não apaga o que já foi enviado: os contatos continuam no Google.
