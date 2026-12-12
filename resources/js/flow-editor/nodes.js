// Os blocos do editor de workflows. Espelha `App\Services\Bot\Flow\NodeType` (tipos e portas de saída): se mudar lá, mude aqui.
//
// `fields` descreve o formulário do painel lateral; `kind` pode ser text, textarea, number, select, lines (um item por linha),
// sector e tag (os dois últimos listam o que o servidor entregou).

const timeout = { key: 'timeout_min', label: 'Minutos sem resposta até ir para a fila', kind: 'number', min: 1, max: 1440 };
const invalid = { key: 'invalido', label: 'Aviso de resposta inválida (opcional)', kind: 'textarea' };

export const BLOCKS = {
    inicio: { icon: 'play', label: 'Início', palette: false, fields: [] },
    mensagem: {
        icon: 'chat',
        label: 'Mensagem',
        palette: true,
        data: { texto: 'Olá, {{nome}}!' },
        fields: [{ key: 'texto', label: 'Texto', kind: 'textarea' }],
    },
    menu_setores: {
        icon: 'list',
        label: 'Menu de setores',
        palette: true,
        data: { texto: 'Com qual setor você quer falar? Responda com o número da opção.', timeout_min: 10 },
        fields: [{ key: 'texto', label: 'Texto antes da lista', kind: 'textarea' }, invalid, timeout],
    },
    menu: {
        icon: 'list',
        label: 'Menu',
        palette: true,
        data: { texto: 'Escolha uma opção:', opcoes: ['Opção 1', 'Opção 2'], timeout_min: 10 },
        fields: [
            { key: 'texto', label: 'Texto antes da lista', kind: 'textarea' },
            { key: 'opcoes', label: 'Opções (uma por linha)', kind: 'lines' },
            invalid,
            timeout,
        ],
    },
    pergunta: {
        icon: 'question',
        label: 'Pergunta',
        palette: true,
        data: { texto: 'Qual é o seu nome?', variavel: 'resposta', validacao: 'texto', timeout_min: 10 },
        fields: [
            { key: 'texto', label: 'Pergunta', kind: 'textarea' },
            { key: 'variavel', label: 'Guardar a resposta na variável', kind: 'text' },
            { key: 'validacao', label: 'Aceitar', kind: 'select', options: [['texto', 'Qualquer texto'], ['email', 'E-mail'], ['numero', 'Só números'], ['cnpj', 'CNPJ'], ['cpf', 'CPF'], ['cep', 'CEP'], ['telefone', 'Telefone com DDD'], ['data', 'Data (dd/mm/aaaa)']] },
            invalid,
            timeout,
        ],
    },
    condicao: {
        icon: 'branch',
        label: 'Condição',
        palette: true,
        data: { kind: 'horario' },
        fields: [
            { key: 'kind', label: 'Verificar', kind: 'select', options: [['horario', 'Dentro do horário de funcionamento'], ['nome', 'O contato já tem nome (inclusive o do perfil do WhatsApp)'], ['retorno', 'O cliente já foi atendido antes'], ['etiqueta', 'Tem uma etiqueta (do contato ou da conversa)'], ['variavel', 'Valor de uma variável']] },
            { key: 'tag_id', label: 'Etiqueta', kind: 'tag', when: { kind: 'etiqueta' } },
            { key: 'var', label: 'Variável', kind: 'text', when: { kind: 'variavel' } },
            { key: 'op', label: 'Comparação', kind: 'select', when: { kind: 'variavel' }, options: [['igual', 'é igual a'], ['diferente', 'é diferente de'], ['contem', 'contém'], ['preenchida', 'está preenchida']] },
            { key: 'valor', label: 'Valor', kind: 'text', when: { kind: 'variavel' } },
        ],
    },
    esperar: {
        icon: 'clock',
        label: 'Esperar',
        palette: true,
        data: { segundos: 3 },
        fields: [{ key: 'segundos', label: 'Segundos mostrando "digitando…" (1 a 30)', kind: 'number', min: 1, max: 30 }],
    },
    midia: {
        icon: 'image',
        label: 'Enviar mídia',
        // Fora da paleta até existir envio do arquivo pela tela: hoje nada grava em bot/. Fluxos antigos com o bloco continuam abrindo.
        palette: false,
        data: { path: '', legenda: '' },
        fields: [
            { key: 'path', label: 'Caminho do arquivo (na pasta bot/ do armazenamento)', kind: 'text' },
            { key: 'legenda', label: 'Legenda (opcional)', kind: 'textarea' },
        ],
    },
    salvar_contato: {
        icon: 'user',
        label: 'Salvar no contato',
        palette: true,
        data: { campo: 'name', variavel: 'resposta' },
        fields: [
            { key: 'campo', label: 'Campo do contato', kind: 'select', options: [['name', 'Nome'], ['email', 'E-mail'], ['company', 'Empresa']] },
            { key: 'variavel', label: 'Valor vindo da variável', kind: 'text' },
        ],
    },
    etiquetar: {
        icon: 'tag',
        label: 'Etiquetar',
        palette: true,
        data: { tag_id: null },
        fields: [{ key: 'tag_id', label: 'Etiqueta', kind: 'tag' }],
    },
    transferir: {
        icon: 'forward',
        label: 'Transferir para setor',
        palette: true,
        data: { setor_id: null, atribuir_a: null, fila_geral: false },
        fields: [
            { key: 'fila_geral', label: 'Fila geral (sem setor): o SLA só conta no horário de funcionamento', kind: 'flag' },
            { key: 'setor_id', label: 'Setor (vazio = o escolhido no menu)', kind: 'sector', when: { fila_geral: false } },
            { key: 'atribuir_a', label: 'Atribuir a (vazio = só a fila)', kind: 'user' },
        ],
    },
    nota: {
        icon: 'note',
        label: 'Nota para a equipe',
        palette: true,
        data: { texto: 'Pedido: {{pedido}}' },
        fields: [{ key: 'texto', label: 'Nota (só a equipe vê; aceita {{variáveis}})', kind: 'textarea' }],
    },
    encerrar: { icon: 'stop', label: 'Encerrar', palette: true, fields: [] },
};

/** Atalhos da paleta: um bloco já configurado, com nome próprio (não são tipos novos). */
export const PALETTE_SHORTCUTS = [{ key: 'horario', label: 'Horário de atendimento', type: 'condicao', data: { kind: 'horario' } }];

/** Dados iniciais de um bloco novo (cópia, para um bloco não alterar o outro). */
export function defaultData(type) {
    return structuredClone(BLOCKS[type]?.data ?? {});
}

/** As portas de saída do bloco, na ordem em que aparecem, com o rótulo mostrado no canvas. */
export function outputsFor(type, data) {
    switch (type) {
        case 'transferir':
        case 'encerrar':
            return [];
        case 'menu_setores':
            return [{ port: 'setor', label: 'Setor escolhido' }];
        case 'condicao':
            // As portas do grafo são sempre `true` e `false`; só o rótulo muda quando a condição é o horário de atendimento.
            return data?.kind === 'horario'
                ? [
                      { port: 'true', label: 'Aberto' },
                      { port: 'false', label: 'Fechado' },
                  ]
                : [
                      { port: 'true', label: 'Sim' },
                      { port: 'false', label: 'Não' },
                  ];
        case 'menu': {
            const options = Array.isArray(data?.opcoes) ? data.opcoes : [];

            return Array.from({ length: Math.max(1, options.length) }, (_, i) => ({ port: `opt:${i + 1}`, label: `${i + 1} - ${options[i] ?? ''}`.trim() }));
        }
        default:
            return [{ port: 'out', label: '' }];
    }
}
