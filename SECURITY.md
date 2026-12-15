# Política de segurança

## Como reportar uma vulnerabilidade

Reporte em privado pelo [aviso privado de vulnerabilidade do GitHub](https://github.com/fluxie-tech/fluxie-inbox/security/advisories/new).

**Não abra issue pública** para falha de segurança. Inclua o que foi feito, o passo a passo para reproduzir e o impacto que você vê. Não envie dados reais de clientes para testar.

## Versões com suporte

Recebe correção de segurança a última Release estável. Versões anteriores e pré-releases (`-rc.N`) não recebem correção; atualize pelo próprio app (Configuração → Sistema).

## O que o projeto já protege

Resumo público dos controles do sistema. A segurança de uma instalação também depende do servidor, do Coolify e das senhas de quem administra.

- **HTTPS e HSTS.** O tráfego é cifrado e o navegador é orientado a usar HTTPS por um ano.
- **Cabeçalhos de segurança.** `X-Frame-Options`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy` e `Cross-Origin-Resource-Policy`.
- **Política de conteúdo (CSP).** Em modo de aplicação, só scripts do próprio domínio (`script-src 'self'`, sem `unsafe-eval`), sem `object`, com `frame-ancestors` fixado. As violações são registradas num endpoint interno.
- **Cookies de sessão.** `Secure`, `HttpOnly` e `SameSite=lax`.
- **CSRF.** Todas as ações de formulário e do painel exigem o token. Só o webhook do WhatsApp é isento, porque valida uma assinatura HMAC própria.
- **Webhook do WhatsApp.** Recusa qualquer requisição sem assinatura válida (HMAC SHA-512, comparação em tempo constante) e descarta eventos repetidos.
- **Autorização.** Toda ação do painel verifica a permissão do usuário, e cada atendente vê só o que o seu perfil e o seu setor permitem.
- **Login.** Limite de tentativas por e-mail e por IP, só para usuário ativo. Não há cadastro público.
- **Senhas.** Mínimo de 12 caracteres, com maiúscula, número e símbolo, e checagem de senha vazada em produção.
- **Tempo real.** Os canais privados do painel só atendem usuário ativo.
- **Segredos.** Arquivos `.env` ficam fora do git, e o repositório não guarda segredo.
- **Dependências.** `composer audit` e `npm audit` rodam no CI, e o Dependabot abre as atualizações.
- **Análise estática.** Larastan no nível máximo e PHPMD.
- **Varreduras automáticas.** Busca de segredos no histórico do git (gitleaks) em cada PR, em cada push na `main` e toda semana. A imagem Docker passa pelo Trivy, que reprova vulnerabilidades críticas e altas que já têm correção. Uma varredura dinâmica passiva (OWASP ZAP) roda toda semana. As ações do CI têm a permissão mínima (`contents: read`).
