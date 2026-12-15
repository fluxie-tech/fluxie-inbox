import { defineConfig } from 'vitepress'

const site = 'https://fluxie-tech.github.io/fluxie-inbox'
const descricao = 'Central de atendimento por WhatsApp, self-hosted: fila por setor, Automação sem código, SLA e auditoria.'

export default defineConfig({
  lang: 'pt-BR',
  title: 'Fluxie Inbox',
  description: descricao,
  base: '/fluxie-inbox/',
  cleanUrls: true,
  lastUpdated: true,

  // O `base` não é aplicado dentro do head: caminho inteiro.
  head: [
    ['link', { rel: 'icon', type: 'image/svg+xml', href: '/fluxie-inbox/favicon.svg' }],
    ['meta', { name: 'theme-color', content: '#1763D1' }],
    ['meta', { property: 'og:type', content: 'website' }],
    ['meta', { property: 'og:locale', content: 'pt_BR' }],
    ['meta', { property: 'og:title', content: 'Fluxie Inbox' }],
    ['meta', { property: 'og:description', content: descricao }],
    ['meta', { property: 'og:image', content: `${site}/imagens/social.png` }],
    ['meta', { name: 'twitter:card', content: 'summary_large_image' }],
  ],

  themeConfig: {
    logo: '/favicon.svg',

    nav: [
      { text: 'Instalar', link: '/instalar/', activeMatch: '/instalar/' },
      { text: 'Manual', link: '/manual/atendente', activeMatch: '/manual/' },
      { text: 'Novidades', link: '/novidades' },
    ],

    sidebar: [
      {
        text: 'Instalar',
        items: [
          { text: 'Instalação no Coolify', link: '/instalar/' },
          { text: 'Primeiros passos', link: '/instalar/primeiros-passos' },
          { text: 'Canal e QR do WhatsApp', link: '/instalar/canal' },
          { text: 'Atualizar', link: '/instalar/atualizar' },
          { text: 'Backup e restauração', link: '/instalar/backup' },
          { text: 'Google Contatos', link: '/instalar/google-contatos' },
          { text: 'Diagnóstico', link: '/instalar/diagnostico' },
        ],
      },
      {
        text: 'Manual',
        items: [
          { text: 'Atendente', link: '/manual/atendente' },
          { text: 'Supervisor', link: '/manual/supervisor' },
          { text: 'Administrador', link: '/manual/administrador' },
        ],
      },
      { text: 'Novidades', link: '/novidades' },
    ],

    socialLinks: [{ icon: 'github', link: 'https://github.com/fluxie-tech/fluxie-inbox' }],

    footer: { message: 'Código aberto sob a licença MIT' },

    editLink: {
      pattern: 'https://github.com/fluxie-tech/fluxie-inbox/edit/main/site/:path',
      text: 'Sugerir uma alteração desta página',
    },

    outline: { label: 'Nesta página' },
    docFooter: { prev: 'Página anterior', next: 'Próxima página' },
    lastUpdated: { text: 'Atualizado em' },
    darkModeSwitchLabel: 'Aparência',
    lightModeSwitchTitle: 'Mudar para o tema claro',
    darkModeSwitchTitle: 'Mudar para o tema escuro',
    sidebarMenuLabel: 'Menu',
    returnToTopLabel: 'Voltar ao topo',
    skipToContentLabel: 'Pular para o conteúdo',
    notFound: {
      title: 'PÁGINA NÃO ENCONTRADA',
      quote: 'Esta página não existe ou mudou de lugar.',
      linkLabel: 'ir para o início',
      linkText: 'Voltar ao início',
    },

    search: {
      provider: 'local',
      options: {
        locales: {
          root: {
            translations: {
              button: { buttonText: 'Buscar', buttonAriaLabel: 'Buscar' },
              modal: {
                displayDetails: 'Mostrar detalhes',
                resetButtonTitle: 'Limpar a busca',
                backButtonTitle: 'Fechar a busca',
                noResultsText: 'Nenhum resultado para',
                footer: {
                  selectText: 'abrir',
                  selectKeyAriaLabel: 'Enter',
                  navigateText: 'navegar',
                  navigateUpKeyAriaLabel: 'seta para cima',
                  navigateDownKeyAriaLabel: 'seta para baixo',
                  closeText: 'fechar',
                  closeKeyAriaLabel: 'Esc',
                },
              },
            },
          },
        },
      },
    },
  },
})
