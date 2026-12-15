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
          html: r.body_html ?? '',
        }))
    } catch (erro) {
      // No CI a página não pode sair vazia em silêncio; localmente o build segue sem a lista.
      if (process.env.GITHUB_ACTIONS === 'true') throw erro
      console.warn('Novidades: não foi possível ler as Releases; a lista fica vazia neste build.', erro)
      return []
    }
  },
})
