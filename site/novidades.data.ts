import { defineLoader } from 'vitepress'

export interface Novidade {
  tag: string
  nome: string
  data: string
  url: string
  html: string
}

interface ReleaseGitHub {
  tag_name: string
  name: string | null
  published_at: string
  html_url: string
  body_html: string | null
  draft: boolean
  prerelease: boolean
}

// O h2 da página é o da versão: os títulos do corpo da Release descem para h3 ou mais, para não quebrar a hierarquia (h1 e h2 viram h3).
const rebaixarTitulos = (html: string) =>
  html.replace(/<(\/?)h([1-6])(?=[\s>])/gi, (_, barra: string, n: string) => `<${barra}h${Math.min(6, Math.max(3, Number(n) + 1))}`)

// Títulos fixos que o GitHub escreve nas notas geradas: em português no site, sem mexer nas Releases.
const TRADUCOES: [RegExp, string][] = [
  [/>What(?:'|&#39;|’)s Changed</g, '>O que mudou<'],
  [/>New Contributors</g, '>Novos contribuidores<'],
  [/<strong>Full Changelog<\/strong>/g, '<strong>Todas as mudanças</strong>'],
]
const traduzir = (html: string) => TRADUCOES.reduce((h, [de, para]) => h.replace(de, para), html)

const API = 'https://api.github.com/repos/fluxie-tech/fluxie-inbox/releases?per_page=50'

export default defineLoader({
  async load(): Promise<Novidade[]> {
    const cabecalhos: Record<string, string> = {
      Accept: 'application/vnd.github.html+json',
      'X-GitHub-Api-Version': '2022-11-28',
    }
    if (process.env.GITHUB_TOKEN) cabecalhos.Authorization = `Bearer ${process.env.GITHUB_TOKEN}`

    try {
      const resposta = await fetch(API, { headers: cabecalhos })
      if (!resposta.ok) throw new Error(`GitHub respondeu ${resposta.status}`)
      const releases = (await resposta.json()) as ReleaseGitHub[]
      return releases
        .filter((r) => !r.draft && !r.prerelease)
        .slice(0, 15)
        .map((r) => ({
          tag: r.tag_name,
          nome: r.name || r.tag_name,
          data: r.published_at,
          url: r.html_url,
          html: traduzir(rebaixarTitulos(r.body_html ?? '')),
        }))
    } catch (erro) {
      // No CI a página não pode sair vazia em silêncio; localmente o build segue sem a lista.
      if (process.env.GITHUB_ACTIONS === 'true') throw erro
      console.warn('Novidades: não foi possível ler as Releases; a lista fica vazia neste build.', erro)
      return []
    }
  },
})
