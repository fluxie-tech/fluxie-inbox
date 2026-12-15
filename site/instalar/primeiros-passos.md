# Primeiros passos

Com o Service no ar, a primeira visita ao seu domínio abre um assistente de instalação. Ele leva poucos minutos.

## 1. Código de instalação

A tela pede um código de instalação. Ele está no Coolify, em **Service → Environment → `SERVICE_PASSWORD_SETUP`**. Copie o valor, cole na tela e continue.

![Primeira tela da instalação: código de instalação e criação do administrador](/imagens/primeiros-passos-claro.webp)

## 2. Criar o administrador

Informe nome, e-mail e senha da primeira pessoa administradora.

::: tip Senha
Em produção a senha precisa ter no mínimo 12 caracteres.
:::

## 3. Empresa

Preencha os dados da empresa (nome e o que o assistente pedir). Dá para ajustar tudo depois, em **Configuração**.

## 4. Segmento

Escolha o segmento que mais se parece com o seu negócio. Ele define o ponto de partida de setores, etiquetas e respostas rápidas:

- **Distribuidora**: já vem com uma estrutura pronta para esse tipo de operação.
- **Em branco**: você monta tudo do zero.

![Escolha do segmento: Distribuidora ou Em branco](/imagens/primeiros-passos-segmento-claro.webp)

## 5. Primeiro canal

O último passo é conectar o número de WhatsApp da empresa, lendo um QR no celular. Você pode pular e fazer depois em **Configuração → Canais**. O passo a passo está em [Canal e QR do WhatsApp](/instalar/canal).

Confirme que o canal fica como **Conectado** e envie uma mensagem de teste.

## Alternativa: criar o administrador pelo terminal

Se a tela de instalação não servir por algum motivo, crie o administrador pelo terminal do serviço `app` (Coolify → Service → `app` → Terminal):

```bash
php artisan app:create-user voce@exemplo.com "Seu Nome" --role=admin
```

O comando pergunta a senha. Rodar de novo com o mesmo e-mail atualiza o usuário.
