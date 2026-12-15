# Primeiros passos

Com o Service no ar, a primeira visita ao seu domínio abre um assistente de instalação. Ele leva poucos minutos.

## 1. Código de instalação

A tela pede um código de instalação. Ele está no Coolify, em **Service → Environment → `SERVICE_PASSWORD_SETUP`**. Copie o valor, cole na tela e continue.

![Tela Instalação com o código da instalação e os dados do primeiro administrador](/imagens/instalar-claro.webp)

## 2. Criar o administrador

Informe nome, e-mail e senha da primeira pessoa administradora.

::: tip Senha
A senha precisa ter no mínimo 12 caracteres, em qualquer ambiente.
:::

## 3. Empresa

Preencha os dados da empresa (nome e o que o assistente pedir). Dá para ajustar tudo depois, em **Configuração**.

![Passo 1 de 3, Sua empresa: logotipo opcional e nome fantasia](/imagens/primeiros-passos-claro.webp)

## 4. Segmento

Escolha o segmento que mais se parece com o seu negócio. Ele define o ponto de partida:

- **Distribuidora**: instala setores e etiquetas prontos para esse tipo de operação e publica a Automação padrão.
- **Em branco**: você monta tudo do zero.

![Passo 2 de 3, Segmento: os modelos Distribuidora, que já traz setores, etiquetas e a Automação padrão, e Em branco](/imagens/primeiros-passos-segmento-claro.webp)

## 5. Primeiro canal

O último passo é conectar o número de WhatsApp da empresa, lendo um QR no celular. Você pode pular e fazer depois em **Configuração → Canais**. O passo a passo está em [Canal e QR do WhatsApp](/instalar/canal).

Confirme que o canal fica como **Conectado** e envie uma mensagem de teste.

## Alternativa: criar o administrador pelo terminal

Se a tela de instalação não servir por algum motivo, crie o administrador pelo terminal do serviço `app` (Coolify → Service → `app` → Terminal):

```bash
php artisan app:create-user voce@exemplo.com "Seu Nome" --role=admin
```

O comando pergunta a senha. Rodar de novo com o mesmo e-mail atualiza o usuário.
