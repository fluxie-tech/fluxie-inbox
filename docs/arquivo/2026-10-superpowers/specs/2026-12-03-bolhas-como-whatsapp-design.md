# Bolhas da conversa mais perto do WhatsApp Web (parte 2 das arestas da inbox)

Pedido do dono em 03/12/2026, no branch `fix/arestas-inbox`, depois da parte 1
(`2026-12-03-arestas-inbox-design.md`). Palavras dele: "a posição das bolhas está ok, somente a funcionalidade e as cores delas não
estão me agradando".

O dono escolheu tudo olhando maquetes lado a lado, em 8 telas do companion visual. As maquetes estão em
`.superpowers/brainstorm/119-1796337140/content/`, que é local e não vai para o repositório. As escolhas estão no ledger
`.superpowers/sdd/2026-12-03-arestas-inbox/progress.md`.

As referências foram:
- os prints do WhatsApp Web e do app em `.referencias/`;
- a pesquisa em `scratchpad/parte2-pesquisa.md`, com as cores do WhatsApp, o método da onda do áudio e o que o WAHA aceita.

## Por quê

O atendente vive no WhatsApp. Quando a conversa do painel se lê como a do celular, ele não precisa traduzir nada.

Hoje a bolha não se parece com a do WhatsApp:
- toda mídia fica dentro do mesmo molde do texto, com 12 × 8 px de respiro e borda, e parece um cartão;
- a figurinha fica dentro de uma bolha;
- a hora desce abaixo da linha do texto;
- a citação começa desalinhada do texto da resposta;
- no escuro, a bolha do cliente é só a borda.

## Objetivos

As bolhas do painel devem se ler como as do WhatsApp Web, no claro e no escuro, mantendo as cores neutras do app:

- texto com a hora na linha do texto;
- mídia com moldura fina;
- figurinha solta;
- cartão de arquivo, citação, reação, separador de dia e cauda como no WhatsApp;
- player de áudio como no WhatsApp.

O áudio do cliente e o áudio mandado pelo celular mostram a mesma onda que o WhatsApp mostra, desde o primeiro quadro.

## Não objetivos e anti-objetivos

- **Posição das bolhas:** fica como está. O dono aprovou.
- **Cores:** sem verde. O dono escolheu as neutras, então a regra "pelo tom, nunca por cor de marca" do `DESIGN.md` continua.
- **PDF:** sem miniatura da primeira página (dono: "não é necessário") e sem número de páginas, que exigiria ler o PDF.
- **Envio do áudio ao cliente:** não muda. Segue como o envio de hoje (`sendVoice`, pelas docs do WAHA). Se a onda chega ao
  celular do cliente fica para outra fatia, que confere com o Swagger do WAHA ligado só durante a verificação (decisão do dono).
  Nesta fatia a onda calculada no painel serve só para desenhar a bolha.
- **Mensagens antigas:** sem preenchimento retroativo da onda no banco. As que chegaram antes desta mudança são decodificadas no
  navegador, já pelo método novo.
- **Barra "Respondendo a…" acima do campo:** não entra. A escolha do dono foi sobre a citação dentro da bolha.
- **Teclado:** nenhum atalho novo (regra do dono).
- **Anti-objetivo:** a caixa reservada da parte 1 não pode voltar a pular. A moldura nova reserva o mesmo tamanho desde o primeiro
  quadro.

## Approaches

Para cada tema, o dono viu de 2 a 4 maquetes e escolheu uma. As alternativas descartadas foram:

- **Margem da mídia:** ficou a moldura de 3 px. Descartadas: o molde de hoje (12 × 8 px) e "sem margem". O dono trocou "sem
  margem" pela moldura depois de ver as duas com a cauda.
- **Figurinha:** ficou solta, com a hora numa pílula 12 px abaixo. Descartadas: a bolha de hoje, a hora sobre a figurinha e as
  distâncias de 8 e 16 px.
- **Arquivo:** ficou o cartão no tom da bolha, com a hora dentro e "Abrir" e "Baixar". Descartado o cartão de hoje.
- **Texto:** ficou a hora na linha do texto. Descartado o jeito de hoje, com a hora mais baixa.
- **Separador de dia:** ficou o texto no meio de uma linha fina. Descartadas a pílula de hoje e a pílula cheia com sombra.
- **Nome:** só o do atendente, dentro da bolha. Descartados o nome fora da bolha nos dois lados (hoje) e o nome dentro nos dois
  lados.
- **Cauda:** ficou a curva na primeira bolha do grupo. Descartados "sem cauda" e o primeiro desenho, um triângulo que o dono
  rejeitou.
- **Citação:** opção A, com a caixa colada na moldura, barra e nome coloridos e até 2 linhas. Descartadas a versão em cinza, a
  versão sem barra com seta e a linha "Respondendo a" sem caixa.
- **Reação:** pílula sem borda, com contorno da cor do fundo. Descartada a pílula com borda de hoje.
- **Avisos:** ícone e texto normal, com a mensagem apagada em itálico. Descartado o rótulo em caixa-alta mono de hoje.
- **Cores:** neutras. Descartado o verde do WhatsApp.
- **Player de áudio:** como o WhatsApp. Descartado o player de hoje.

## Design

Os valores vêm das maquetes. Os que dizem "decisão do assistente" não passaram pelo dono e podem ser corrigidos na revisão.

1. **Moldura e cores das bolhas.** As bolhas ficam cheias e sem borda, com uma sombra fina (`0 1px .5px rgb(0 0 0 / .13)`).
   - **Cantos:** 8 px. Hoje são 12 px; 8 px é o do WhatsApp e o das maquetes.
   - **Cliente:** `surface`. No escuro, `#27272a`; deixa de ser vazada.
   - **Equipe:** `bubble-out`, como hoje.
   - **Fundo da conversa:** no escuro fica o `canvas` de hoje. No claro passa a `muted` (`#f4f4f5`), para a bolha branca do cliente
     se destacar sem borda. Decisão do assistente, igual à maquete.
   - **Automação** (índigo a 15 %) e **nota interna** (âmbar): ficam como estão. O dono viu as duas na tela de cores.
   - **Enviada pelo celular:** mantém a borda tracejada.
   - **Onde entra o fundo `muted`:** nas duas áreas que rolam a conversa, a do Inbox (`vt-talk-list`) e a do Histórico. A emenda
     com o cabeçalho e o campo de resposta é conferida no navegador (decisão do assistente).
2. **Cauda.** Só a primeira bolha de cada grupo (a mesma regra de agrupamento de hoje) tem o canto de cima, do lado do autor, reto.
   Ali entra uma cauda curva de 8 × 13 px, em SVG da cor da bolha (`--bubble-bg`), por fora da bolha.
   - A curva é a da tela 3 (`M8 0H2.6C.9 0 .2 1.4 1.3 2.9L8 12z`, espelhada no lado direito).
   - As bolhas seguintes do grupo ficam com os quatro cantos arredondados. Hoje elas têm o canto do autor menor; essa regra sai.
   - A bolha tracejada ("Enviada pelo celular") não tem cauda, porque a cauda cheia deixaria uma emenda sobre a borda tracejada
     (decisão do assistente).
3. **Texto.** A hora e os tiques ficam na linha de base da última linha do texto, à direita. Quando não cabem, descem para uma linha
   própria, também à direita.
   - O respiro do texto fica perto de 6 px em cima e embaixo e de 8 a 10 px dos lados (decisão do assistente, valores da maquete).
4. **Nome.** Só a bolha da equipe leva o nome do atendente: na primeira bolha do grupo, dentro dela, no topo, em 12 px semibold.
   - A bolha do cliente não leva nome, porque o cabeçalho já diz quem é.
   - A linha de autor de fora da bolha sai.
   - Continua "Você" para o próprio usuário (decisão do assistente; a regra de hoje).
   - Automação e celular seguem sem nome.
5. **Foto e vídeo.** A mídia fica dentro de uma moldura de 3 px da cor da bolha.
   - Cantos da mídia: 6 px, encaixados nos 8 px da bolha.
   - Na foto, a hora fica numa pílula sobre a mídia, no canto inferior direito (o modo `overlay` de hoje). No vídeo ela continua
     no topo, como hoje, porque embaixo ficam os controles do player (decisão do assistente).
   - Com legenda, o texto vem abaixo com o respiro do item 3.
   - As caixas reservadas da parte 1 (`w-72`, `aspect-ratio`, `max-h-80`, vídeo 9:16 e 16:9) ficam iguais por dentro da moldura.
   - O menu da bolha sobre a mídia continua como círculo flutuante.
6. **Figurinha.** Sem bolha, sem fundo e sem borda. Isso vale quando a figurinha tem arquivo, não cita outra mensagem, não foi
   apagada e não veio do celular nem da automação. Nos outros casos fica a bolha normal com a moldura do item 5. São eles: citação,
   apagada, tracejada, rótulo da automação, "Carregando mídia…" e "Arquivo expirado" (decisão do assistente).
   - A reação fica presa embaixo da figurinha, do lado em que fica a hora.
   - Tamanho: 160 px, como na caixa da parte 1.
   - 12 px abaixo dela vem uma pílula com a hora, da cor que a bolha teria, com 12 px de texto, `2px 8px` de respiro e a sombra
     fina.
   - Na do cliente a pílula fica à esquerda. Na nossa fica à direita, com os tiques.
   - O menu vira o círculo flutuante.
7. **Arquivo e PDF.** O cartão fica dentro da moldura de 3 px, sem borda, num tom mais escuro que a bolha (preto translúcido).
   - Selo do tipo: 34 px.
   - Nome em até 2 linhas e meta "PDF · 5,1 MB".
   - A hora e os tiques ficam dentro do cartão, embaixo à direita.
   - Abaixo do cartão, ainda na bolha, vêm os botões de texto. No PDF são "Abrir", que abre a prévia da parte 1, e "Baixar", lado a
     lado. Nos outros tipos fica só "Baixar", como hoje (decisão do assistente).
   - Não há miniatura.
8. **Citação** (opção A). Caixa colada na moldura de 3 px, com cantos de 6 px e fundo preto translúcido sobre a bolha.
   - Barra à esquerda de 3 px.
   - Nome de quem foi citado em semibold, na cor da citação. A cor é índigo: `#4338ca` no claro e `#a5b4fc` no escuro, como na
     maquete escolhida, num token próprio (`--color-quote`) que entra no `ThemeTokensTest`.
   - Trecho em `ink-2`, até 2 linhas.
   - Miniatura quadrada à direita na citação de foto ou figurinha, como hoje.
   - Clicar continua levando à mensagem citada.
   - `quote-preview.blade.php` também desenha a barra "Respondendo a…" do campo, que não muda. Por isso o partial ganha um parâmetro
     para a aparência da bolha, e a barra do campo fica como está.
9. **Reação.** Pílula sem borda, com fundo `surface` e um contorno de 2 px da cor do fundo da conversa. Fica presa embaixo da bolha,
   à esquerda, como hoje.
10. **Avisos dentro da bolha.**
    - **Mensagem apagada:** ícone de proibido e texto em itálico, 13 px, `ink-2`. Dentro da bolha o texto secundário é `ink-2`,
      porque o `ink-3` não passa no contraste (`ThemeTokensTest`).
    - **Enviada pelo celular:** ícone de celular e "Enviada pelo celular" em 12 px `ink-2`, no lugar do rótulo mono em caixa-alta.
    - **Automação:** mantém o rótulo de hoje. O dono não o viu nessa escolha (decisão do assistente).
11. **Separador de dia.** "Hoje", "Ontem", o dia da semana ou a data, em 12 px `ink-2` (o `ink-3` sobre `muted` fica abaixo de 4,5:1), no meio de uma linha fina `line` que vai até
    as bordas da coluna. Substitui a pílula.
12. **Player de áudio** (estilo WhatsApp).
    - Play sem círculo, com ícone de 22 px.
    - Barras de 2 px com 1,4 px de vão, e o número de barras segue a largura, como hoje.
    - Uma bolinha de 11 px (cor `read`) marca a posição tocada sobre a onda.
    - A velocidade "1×" só aparece enquanto o áudio toca. O espaço dela fica reservado (`invisible`), para a onda não mudar de
      largura nem recalcular as barras quando ela aparece.
    - Duração e hora seguem na linha de baixo. O microfone fica só no áudio do cliente, como hoje.
13. **Onda vinda do WhatsApp.** O áudio recebido e o mandado pelo celular trazem no proto `audioMessage.waveform`: base64 de 64 bytes,
    de 0 a 100, como no evento 404 do staging.
    - O valor é gravado na mensagem ao chegar, também na importação do histórico. Vira nulo quando falta, quando não são 64 valores
      de 0 a 100, ou quando é toda igual (zerada ou constante). O eco de um áudio gravado no painel pode chegar zerado, porque o GOWS
      não calcula a onda; com nulo, ele cai na decodificação do navegador e não fica reto.
    - Também é gravada a duração do proto (`seconds`, em segundos inteiros, nula se faltar ou não for positiva). Assim a duração
      aparece desde o primeiro quadro, junto com a onda (decisão do assistente).
    - A bolha desenha essa onda desde o primeiro quadro, sem baixar o arquivo. Ela já vem em 0 a 100 e é desenhada direto, sem
      renormalizar. Com a onda do servidor, o arquivo só é baixado ao tocar.
    - Precedência: a onda do servidor vale mais que a guardada no navegador.
    - Sem onda do WhatsApp (áudio gravado no painel, ou áudio antigo), o navegador decodifica como hoje, mas com o método do
      WhatsApp: 64 blocos, média do valor absoluto de cada um, normalizada pelo maior bloco e levada a 0–100. O resultado fica
      guardado no `localStorage`, como na parte 1. A chave do `localStorage` muda de versão, para as ondas guardadas pelo método
      antigo serem refeitas pelo novo.

## Para o construtor

- **Onde gravar a onda:** coluna nova em `messages`, com o nome e o tipo à escolha. O leitor fica junto do `ProtoMedia` da parte 1.
  Testar que o base64 é validado (64 valores de 0 a 100; fora disso, nulo).
- **Teste do "pula":** a moldura e a figurinha sem bolha não podem mudar a caixa reservada.
- **Contraste:** entram no `ThemeTokensTest` o token novo da citação, o fundo novo da conversa (`muted` no claro, com o separador
  de dia e o contorno da reação) e o aviso de mensagem apagada. Esse aviso fica em `transcript.blade.php`, que o teste de "sem
  `ink-3` nas bolhas" ainda não varre: o teste passa a varrer esse arquivo.
- **`DESIGN.md`:** a seção "Conversa (signature)" é reescrita no mesmo commit de cada mudança.
- **Testes afetados:** os testes Blade que olham classe ou texto das bolhas (`InboxMediaTest`, `ViewConventionsTest` e outros) vão
  quebrar. Rodar a suíte inteira no portão 7, não só os afetados (lição da parte 1).
- **Conferência visual:** nas três resoluções, claro e escuro, comparando com as maquetes.
