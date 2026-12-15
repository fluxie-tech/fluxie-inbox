# Manual do administrador

O administrador é o dono da instalação: cuida dos setores, do horário, das pessoas e da identidade da empresa. Tudo fica em **Configuração**. O administrador também tem o que o supervisor tem; veja o [Manual do supervisor](/manual/supervisor).

## Setores

Em **Configuração → Setores** você cria os setores que recebem conversas (por exemplo, Vendas, Financeiro e SAC). Cada setor tem um estado:

- **Ativo:** aparece no menu e recebe conversas.
- **Fora do menu:** não aparece no menu da Automação, mas continua recebendo transferências.
- **Desativado:** não recebe nada novo, e o histórico permanece.

Só dá para apagar um setor que nunca foi usado.

![A lista de setores com o estado de cada um.](/imagens/setores-claro.webp)

## Horário de atendimento e SLA

Em **Configuração → Horário e SLA**:

- **Faixas de atendimento:** ligue os dias em que a empresa atende e defina as faixas. Várias faixas no mesmo dia permitem pausa de almoço. Dia desligado fica fechado.
- **Prazo de primeira resposta (SLA):** quantos minutos de funcionamento valem até a primeira resposta humana, e a **meta de SLA cumprido** (de 1 a 100 %). Esses valores alimentam os Relatórios e os alertas de espera.
- **Resposta automática fora do horário:** liga ou desliga a resposta e permite trocar o texto.

![A configuração do horário de atendimento por dia, com as faixas.](/imagens/horario-claro.webp)

::: warning Sem nenhum dia aberto
Se nenhum dia estiver ligado, o sistema considera que o atendimento está sempre aberto.
:::

### Feriados

Em **Configuração → Feriados** você cadastra as datas em que a empresa fecha: nesses dias o atendimento fica fechado o dia todo. Cada feriado tem data, nome e tipo (nacional, estadual, municipal, facultativo ou da empresa). Também é possível importar uma lista de feriados a partir de um arquivo.

## Usuários e papéis

Em **Configuração → Usuários** você cadastra quem usa o sistema.

| Papel | O que faz |
|---|---|
| **Atendente** | Atende os setores em que foi cadastrado |
| **Supervisor** | Vê todos os setores, redistribui conversas, mantém etiquetas, respostas rápidas e Automação, e gerencia atendentes |
| **Administrador** | Tudo isso, mais as configurações da instalação |

Para cada pessoa você define nome, e-mail, papel, senha e os **setores** em que atende. Duas opções merecem atenção:

- **Pode transferir e tomar tickets:** libera o atendente para transferir as próprias conversas e assumir a de um colega do mesmo setor.
- **Atende até N conversas ao mesmo tempo:** aparece só na tela Equipe, como referência (por exemplo, 3 de 5). Não bloqueia nada.

Para tirar o acesso de alguém, use **Desativar**. O histórico dessa pessoa fica. Dá para **Reativar** depois.

![A lista de usuários com papel, setores e estado.](/imagens/usuarios-claro.webp)

## Empresa

Em **Configuração → Empresa**:

- **Nome fantasia** da empresa.
- **Logotipo:** aparece no menu, na tela de login e no centro do QR do WhatsApp. Use uma imagem quadrada. Sem logotipo, o sistema usa a inicial do nome.
- **Cor do sistema:** vale para todos e muda a cor dos botões e da seleção.
- **Assinatura:** opcionalmente, as mensagens enviadas pelo painel levam o nome de quem enviou, no início ou no fim do texto.
- **Contato para acesso:** quem aparece na tela de login para o usuário pedir ajuda.

![A configuração da empresa com nome, logotipo e cor do sistema.](/imagens/empresa-claro.webp)

## Outras configurações

Também em **Configuração**:

- **Motivos de encerramento:** a lista que o atendente vê ao encerrar. Cada motivo pode exigir resumo.
- **Encerramento automático:** encerra conversas paradas depois de um tempo, com aviso e despedida opcionais, e define até quando dá para **Reabrir**.
- **Anexos e retenção:** o prazo para guardar arquivos. O texto das mensagens e o protocolo ficam para sempre.

## Auditoria do sistema

A **Auditoria** tem duas abas. A aba **Tickets** (descrita no [Manual do supervisor](/manual/supervisor#auditoria)) mostra o que mudou em cada atendimento. A aba **Sistema** só o administrador vê: ela registra acessos, usuários, backups e restaurações e mudanças de configuração, com data e hora, grupo, ação, o que aconteceu e o endereço IP. Filtre por **período**, **usuário** e **grupo**. Nada é editado, e os registros ficam por 365 dias.

![A aba Sistema da Auditoria, com data e hora, grupo, ação, o que aconteceu e o endereço IP de cada evento.](/imagens/auditoria-claro.webp)

## Instalação e manutenção

O que envolve o servidor tem páginas próprias:

- [Primeiros passos](/instalar/primeiros-passos): empresa, segmento e canal na primeira vez.
- [Canal e QR do WhatsApp](/instalar/canal): conectar e reconectar o número.
- [Backup e restauração](/instalar/backup): cópias de segurança pela própria tela.
- [Atualizar](/instalar/atualizar): atualização pelo botão do sistema.
- [Google Contatos](/instalar/google-contatos) e [Diagnóstico](/instalar/diagnostico).

::: danger Faça backup antes de restaurar ou de atualizar à mão
Restaurar um backup substitui os dados atuais, e a atualização feita à mão no Coolify não faz backup sozinha. Baixe uma cópia recente antes. O botão **Atualizar** de **Configuração → Sistema** já faz o backup por você.
:::
