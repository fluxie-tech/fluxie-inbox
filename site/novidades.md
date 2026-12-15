<script setup>
import { data as novidades } from './novidades.data'

function dataPtBr(iso) {
  return new Date(iso).toLocaleDateString('pt-BR', { timeZone: 'America/Sao_Paulo' })
}
</script>

# Novidades

A lista vem das Releases estáveis do GitHub, lida no momento do build. Para ver todas as versões, incluindo as de teste, acesse [todas as Releases](https://github.com/fluxie-tech/fluxie-inbox/releases).

<div v-for="r in novidades" :key="r.tag">

<h2 :id="r.tag">{{ r.nome }}</h2>

<p>Publicada em {{ dataPtBr(r.data) }}. <a :href="r.url">Ver a Release no GitHub</a></p>

<div class="vp-doc" v-html="r.html" />

</div>
