# Evolução da interface, fatia 6: login e Empresa

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A tela de login mostra o primeiro nome do administrador certo de cada instalação, escolhido em Configuração → Empresa.

**Architecture:** Uma chave nova em `CompanySettings` guarda o id escolhido; uma classe pequena resolve quem aparece (escolhido se ainda for
admin ativo, senão o admin ativo mais antigo, senão ninguém). O login só lê o primeiro nome resolvido.

**Tech Stack:** Laravel 13, Livewire 4.4, Flux 2 grátis, PHPUnit 12.

**Spec:** `docs/superpowers/specs/2026-11-30-ui-evolucao-design.md` (seção "Fatia 6: login e Empresa"). Levantamento:
`.superpowers/sdd/fatia6-7-levantamento.md` (seções 1–4).

## Global Constraints

- Branch `feat/ui-evolucao`; commits em português com prefixo e `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Nenhum menor fica para trás; `DESIGN.md` no mesmo commit quando mudar o que ele descreve; nada abaixo de 12 px; alvo ≥ 24 px.
- O login é público: mostra **só o primeiro nome** (decisão do dono), nunca e-mail nem sobrenome.
- Critério de admin ativo: o mesmo de `AlertRecipients::admins()` (papel admin e `active`).
- Postgres de teste na porta 5433; uma rodada de testes por vez. Blade condensado: `caveman_retrieve` antes de editar.

Decisão da controladora (sem o dono, para conferir): a tela Empresa não audita hoje; a troca do contato ganha uma ação própria de
auditoria (`AccessContactUpdated`, grupo Configurações), registrada só quando o contato muda.

## Review Focus

1. Admin escolhido que perde o papel ou é desativado: o login cai para o admin ativo mais antigo, sem erro (T1).
2. Nome com espaço no começo ou nome de uma palavra só: primeiro nome certo (T1).
3. Nenhum admin ativo: "Fale com o administrador do sistema." (T1).
4. Id adulterado vindo do navegador (usuário que não é admin ativo): recusado com mensagem, nada gravado (T2).
5. Usuário excluído depois de escolhido: o login não quebra (T1).

---

### Task 1: Quem aparece no login

**Files:**
- Create: `app/Support/AccessContact.php`
- Modify: `app/Settings/CompanySettings.php` (`accessContactUserId(): ?int`, chave `company.access_contact_user_id` em `KEYS`),
  `resources/views/pages/auth/login.blade.php` (~linha 46)
- Test: `tests/Feature/Auth/AccessContactTest.php`, `tests/Feature/Auth/LoginScreenTest.php`

**Interfaces:**
- Produces: `AccessContact::user(): ?User` (o escolhido se for admin ativo; senão o admin ativo mais antigo por `created_at`, depois
  `id`; senão `null`) e `AccessContact::firstName(): ?string` (primeira palavra do nome sem espaços nas pontas; `null` sem
  usuário).

Texto do login: "O acesso é criado pelo administrador. Precisa de um novo? Fale com {Primeiro}." ou, sem admin, "… Fale com o
administrador do sistema." Some o "Rafael Costa".

- [ ] **Step 1: Testes que falham:** escolhido ativo → ele; escolhido que virou supervisor → o admin ativo mais antigo; escolhido
  inativo → idem; escolhido excluído (id que não existe) → idem; empate de `created_at` → menor id; sem admin ativo → `null` e o
  texto genérico; " Jessé Pasqualin" → "Jessé"; o login não contém "Rafael Costa" nem sobrenome do admin.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar.**
- [ ] **Step 4: Rodar e ver passar**, mais `tests/Feature/Auth`.
- [ ] **Step 5: Commit** — `feat: login mostra o primeiro nome do administrador da instalação`

---

### Task 2: Campo "Contato para acesso" na Empresa

**Files:**
- Modify: `app/Livewire/Settings/Company.php`, `resources/views/livewire/settings/company.blade.php`, `app/Enums/AuditAction.php`
  (`AccessContactUpdated`), `app/Support/AuditLogText.php` (o `match` é exaustivo)
- Test: `tests/Feature/Livewire/CompanyPageTest.php`, `tests/Feature/Audit/SettingsAuditTest.php`, `tests/Unit/AuditActionTest.php`
  (ou onde a contagem de ações estiver)

**Interfaces:**
- Consumes: `AccessContact` (T1), `CompanySettings::accessContactUserId()`.

`flux:select` "Contato para acesso" (modelo: o select de posição da assinatura, `company.blade.php` ~42–45) com os admins ativos
(nome completo) e a opção vazia "Automático (o administrador mais antigo)"; descrição "Aparece na tela de login, só o primeiro nome."
Valor salvo pelo mesmo "Salvar" da Empresa. Validação: vazio ou id de admin ativo; senão "Escolha um administrador ativo.". Auditoria
`AccessContactUpdated` com o nome escolhido (ou "automático") só quando o valor muda.

- [ ] **Step 1: Testes que falham:** a lista tem só admins ativos; salvar um admin grava e o login mostra o primeiro nome dele;
  vazio volta ao automático; id de supervisor ou de inativo é recusado com a mensagem; a auditoria registra a troca e não registra
  quando o valor não muda; a frase da auditoria aparece na tela de Auditoria; salvar a Empresa não mexe no SLA (teste atual).
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar.**
- [ ] **Step 4: Rodar e ver passar.**
- [ ] **Step 5: Commit** — `feat: contato para acesso escolhido na Empresa`

---

## Fim da fatia

Portão 7 completo como último passo e conferência do `conferente-visual` (login deslogado nas três resoluções e nos dois temas; tela
Empresa com o select), console sem erro.
