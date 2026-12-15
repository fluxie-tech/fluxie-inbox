# Canal e QR do WhatsApp

Um **canal** é um número de WhatsApp ligado ao sistema. Você conecta e gerencia os canais em **Configuração → Canais**. O Fluxie conversa com o WhatsApp por meio do WAHA, que roda dentro do seu próprio Service.

![Cartão do canal mostrando o QR para ler no WhatsApp](/imagens/canal-qr-claro.webp)

## Conectar com QR

1. Em **Configuração → Canais**, abra o canal e clique em **Conectar**.
2. Quando o estado mudar para **Aguardando QR**, o QR aparece no cartão. Ele é renovado sozinho.
3. No celular do número, abra o WhatsApp, entre em **Aparelhos conectados** e leia o QR.
4. O estado muda para **Conectado**.

## Conectar com código de pareamento

Se não der para ler o QR (por exemplo, o celular é o próprio aparelho que está abrindo a tela):

1. No cartão do canal em **Aguardando QR**, abra **Mais opções** e escolha **Código de pareamento**.
2. Digite o telefone do WhatsApp e clique em **Gerar código**.
3. No WhatsApp, vá em **Aparelhos conectados → Conectar aparelho → Conectar com número de telefone** e digite o código.

## Estados do canal

| Estado | O que significa |
|---|---|
| Parado | A sessão está desligada. |
| Iniciando | A sessão está subindo; espere um pouco. |
| Aguardando QR | Falta ler o QR (ou usar o código de pareamento). |
| Senha do aparelho / Confirmar senha do aparelho | O WhatsApp pediu uma confirmação de segurança no celular. |
| Conectado | Tudo certo: o canal recebe e envia mensagens. |
| Falhou | Houve um erro; veja o [diagnóstico](/instalar/diagnostico). |

## Outras ações do canal

- **Reconectar** ou **Gerar novo QR**, para trocar o aparelho ou refazer a ligação.
- **Recuperar mensagens**, no menu **Mais ações**, busca no WhatsApp o que não chegou ao sistema em um período (de 1 hora a 72 horas). Repetir não duplica nada, e a recuperação também roda sozinha depois de uma queda e de madrugada.
- **Importar histórico**, que traz conversas antigas como histórico encerrado e não bloqueia o atendimento.
- **Desconectar**, **Desativar** e **Apagar canal**.

::: warning Desconectar desvincula o aparelho
Depois de desconectar ou desativar, para voltar é preciso ler o QR de novo.
:::
