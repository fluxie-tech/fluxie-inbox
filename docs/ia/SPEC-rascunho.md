# SPEC: escolha do framework/SDK de IA

## Objetivo

Escolher o framework/SDK de IA do Fluxie Inbox (Laravel 13, PHP 8.3, Livewire 4, PostgreSQL, filas Redis, Coolify) e provar a escolha com uma
funcionalidade pequena num branch. A IA ainda não existe no código; as regras de produto estão em `docs/automacao-e-ia.md`.

Usos que o SDK precisa cobrir (decisão do dono, 14/12):

1. **Copiloto:** rascunha a resposta no campo; o atendente revisa e envia.
2. **Agente:** responde o cliente na triagem (ponto de entrada: `BotEntry`) e passa para humano com motivo gravado.
3. **Resumo e classificação:** resume a conversa, sugere setor/etiqueta, extrai dados (CPF, pedido).
4. **Base de conhecimento (RAG):** responde com base em documentos da empresa, citando as fontes.
5. **Segundo cérebro:** memória curada (resumos e classificações por contato e da empresa) que a IA consulta. Se ela entra direto no prompt
   ou por busca vetorial (RAG) fica em aberto: o SDK precisa permitir os dois.

## Critérios de escolha

Eliminatório (decisão do dono: só este elimina; os demais pesam):

- **Compatível com o app hoje:** o pacote resolve contra o `composer.lock` atual (`laravel/framework ^13.17`, PHP `^8.3`, imagem com PHP 8.5,
  `symfony/yaml ^8.1`, `predis ^3.7`) com `minimum-stability: stable`, conferido com `composer require <pacote> --dry-run`; versão só beta sai.
  Para serviço à parte: contrato com o Laravel (HTTP ou fila) e imagem que roda no Coolify.
Pesam (decisão do dono, 14/12), nesta ordem:

- **Provedor trocável:** nuvem (Claude, OpenAI, Gemini) e local (Ollama ou compatível) pela mesma interface; o administrador escolhe na Configuração.
- **Saída estruturada** (JSON validado por esquema) para classificação e extração.
- **Ferramentas (tool calling)** para o modo agente usar os efeitos que já existem (nota, etiqueta, transferir, encerrar).
- **Embeddings** para RAG e segundo cérebro.
- **Teste sem rede:** provedor falso ou gravação de respostas, para a suíte rodar sem chave (régua do `CONSTRAINTS.md`).
- **Licença livre** e manutenção ativa (release nos últimos 6 meses).

- Encaixe no Laravel: filas, eventos, config, Larastan/PHPMD sem supressão.
- Streaming (copiloto escrevendo no campo, via Reverb).
- Onde guardar os vetores: pgvector no PostgreSQL que já temos versus serviço novo.
- Custo de operação no Coolify (contêiner a mais, memória) e de dependências (`composer audit`).
- Rastreio: registro de prompt, resposta, tokens e custo por chamada, para auditoria e métricas (resolvido/assistido/passado pela IA).

## Candidatos

Comparar os dois caminhos lado a lado (decisão do dono). Lista inicial, a confirmar pela pesquisa (nome, existência e estado):

- **Pacote PHP no Laravel:** Laravel AI SDK (oficial), Prism PHP, Neuron AI, LarAgent; outros que a pesquisa achar.
- **Serviço à parte** (contêiner próprio, falando com o Laravel por HTTP ou fila): LangGraph/LangChain (Python), Pydantic AI (Python),
  Vercel AI SDK (Node), Claude Agent SDK; outros que a pesquisa achar.

Fatos de versão, provedores e recursos vêm da documentação atual (Context7 ou site oficial), com link, nunca de memória.

## Entregas

Em ordem, com uma parada:

1. **Pesquisa** só leitura, um agente por caminho (PHP e serviço à parte) em paralelo; a sessão principal confere as eliminações.
2. **ADR** em `docs/adr/0001-sdk-de-ia.md` (pasta nova): tabela dos candidatos contra os critérios, cada célula com link e data da fonte; todo
   candidato eliminado diz qual critério falhou; recomendação e o que ficou de fora.
3. **Parada:** o dono escolhe o SDK (AskUserQuestion) com o ADR na mão. Nada de código antes.
4. **Prova** no branch, com o SDK escolhido: para um ticket, **resumo da conversa + setor e etiquetas sugeridos** em JSON validado por esquema
   (uso 3), provedor trocado por configuração, chamada numa fila, teste com o provedor falso do SDK. Sem tela além do mínimo para ver o resultado.
   Ferramentas e embeddings ficam conferidos só pela documentação no ADR.
5. A prova **não** segue a autonomia até o staging do `CLAUDE.md`: fica no branch, sem merge, sem rc e sem staging, até o dono pedir.

## Comandos

- Testes: `composer test:fast`; régua completa: `composer check:full`.
- Auditoria de dependência: `composer security:audit`.

## Estrutura

- Código da IA em `app/Services/Ai/` (novo), seguindo o padrão de `app/Services/Bot/`.
- Configuração do provedor em `config/` e `.env.example` (sem chave real).

## Estilo e testes

- Segue `CONSTRAINTS.md` e `DESIGN.md`; nenhuma supressão nova.
- A prova tem teste de feature com o provedor falso: entrada (mensagens do ticket) e saída (resumo gravado/mostrado).
- Nenhum teste chama a rede.

## Limites

- **Sempre:** citar a fonte de cada fato sobre um SDK; manter a IA fora da conta de resposta humana se a prova gravar mensagem (não deve gravar).
- **Perguntar antes:** adicionar contêiner ao compose; mandar dado real de cliente a um provedor externo; adotar pgvector.
- **Nunca:** chave de API no git; prova em produção ou no staging com dado da Dimetal sem pedido; ler `.env` ou `.env.coolify.local`.

## Em aberto (decidir no ADR ou com o dono)

- Aviso ao cliente de que fala com IA (já está em aberto no `PRODUCT.md`).
- Qual provedor a Dimetal usa primeiro.
- Segundo cérebro direto no prompt ou por RAG (recomendação da sessão: direto no prompt primeiro, RAG quando não couber).
