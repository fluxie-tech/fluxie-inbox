<?php

namespace App\Support;

use App\Models\User;

use function array_filter;
use function array_values;
use function explode;
use function in_array;

/**
 * A lista única do que o menu mostra. A sidebar e a navegação das páginas de configuração leem daqui; o portão
 * de cada rota (`can:*` em `routes/web.php`) continua sendo a barreira real, e esta lista só decide o que aparece.
 */
class Navigation
{
    public const SECTION_ATENDIMENTO = 'Atendimento';

    public const SECTION_ACOMPANHAMENTO = 'Acompanhamento';

    public const SECTION_CONFIGURACAO = 'Configuração';

    /** @return list<NavItem> */
    public static function items(): array
    {
        $item = fn (string $label, string $route, ?string $gate, string $section, string $group, string $icon, ?string $match = null): NavItem => new NavItem($label, $route, $gate, $section, $group, $icon, $match ?? $route);
        $work = self::SECTION_ATENDIMENTO;
        $follow = self::SECTION_ACOMPANHAMENTO;
        $config = self::SECTION_CONFIGURACAO;

        return [
            $item('Fila', 'inbox', null, $work, '', 'inbox'),
            $item('Contatos', 'contatos', null, $work, '', 'user-group'),
            $item('Histórico', 'historico', null, $work, '', 'archive-box'),
            $item('Equipe', 'team', 'supervisor', $follow, '', 'users'),
            $item('Relatórios', 'relatorios', 'supervisor', $follow, '', 'chart-bar'),
            // Supervisor e admin mexem nos workflows toda semana: fica na barra, não dentro de Configuração.
            $item('Automação', 'automacao', 'supervisor', $follow, '', 'cpu-chip', 'automacao*'),
            $item('Auditoria', 'auditoria', 'supervisor', $follow, '', 'shield-check', 'auditoria*'),
            $item('Setores', 'configuracoes.setores', 'admin', $config, 'Atendimento', 'squares-2x2'),
            $item('Horário e SLA', 'configuracoes.horario', 'admin', $config, 'Atendimento', 'clock'),
            $item('Feriados', 'configuracoes.feriados', 'admin', $config, 'Atendimento', 'calendar-days'),
            $item('Encerramento automático', 'configuracoes.encerramento-automatico', 'admin', $config, 'Atendimento', 'archive-box'),
            $item('Motivos de encerramento', 'configuracoes.motivos', 'admin', $config, 'Atendimento', 'check-circle'),
            $item('Respostas rápidas', 'configuracoes.respostas', 'supervisor', $config, 'Atendimento', 'bolt'),
            $item('Etiquetas', 'configuracoes.etiquetas', 'supervisor', $config, 'Atendimento', 'tag'),
            $item('Usuários', 'configuracoes.usuarios', 'supervisor', $config, 'Equipe', 'users'),
            $item('Canais', 'configuracoes.canais', 'admin', $config, 'Canais e integrações', 'chat-bubble-left-right'),
            $item('Google Contatos', 'configuracoes.google', 'admin', $config, 'Canais e integrações', 'link', 'configuracoes.google*'),
            $item('Empresa', 'configuracoes.empresa', 'admin', $config, 'Empresa e sistema', 'building-office'),
            $item('Anexos e retenção', 'configuracoes.retencao', 'admin', $config, 'Empresa e sistema', 'trash'),
            $item('Backup', 'configuracoes.backups', 'admin', $config, 'Empresa e sistema', 'circle-stack', 'configuracoes.backups*'),
            $item('Sistema', 'configuracoes.sistema', 'admin', $config, 'Empresa e sistema', 'arrow-path'),
        ];
    }

    public function find(string $routeName): ?NavItem
    {
        foreach (self::items() as $item) {
            if ($item->route === $routeName) {
                return $item;
            }
        }

        return null;
    }

    /**
     * Tudo que o usuário pode abrir (a barra e Configuração): também a lista da busca Ctrl+K.
     *
     * @return list<NavItem>
     */
    public function visible(User $user): array
    {
        return array_values(array_filter(self::items(), fn (NavItem $item): bool => $item->gate === null || $user->can($item->gate)));
    }

    /** @return list<NavItem> */
    private function settingsItems(User $user): array
    {
        return array_values(array_filter($this->visible($user), fn (NavItem $item): bool => $item->section === self::SECTION_CONFIGURACAO));
    }

    /**
     * Os destinos fora de Configuração, que a sidebar lista direto.
     *
     * @return list<NavItem>
     */
    public function primary(User $user): array
    {
        $primary = [];

        foreach ($this->visible($user) as $item) {
            if ($item->section !== self::SECTION_CONFIGURACAO) {
                $primary[] = $item;
            }
        }

        return $primary;
    }

    /**
     * Os destinos da barra lateral por título de grupo (Atendimento, Acompanhamento), na ordem da lista; só os grupos com item para a pessoa.
     *
     * @return array<string, list<NavItem>>
     */
    public function primaryGroups(User $user): array
    {
        $groups = [];

        foreach ($this->primary($user) as $item) {
            $groups[$item->section][] = $item;
        }

        return $groups;
    }

    /** As rotas que a barra inferior do celular mostra direto; o resto cai no "Mais". */
    private const BAR_ROUTES = ['inbox', 'contatos', 'historico'];

    /** Só abrem no computador (a partir de `lg`): o "Mais" não as lista; a sidebar e a busca Ctrl+K continuam com elas (a tela avisa no celular). */
    private const DESKTOP_ONLY_ROUTES = ['automacao'];

    /** O que o "Mais" não lista: a barra já mostra uns e outros só abrem no computador. */
    private const NOT_IN_MORE_ROUTES = [...self::BAR_ROUTES, ...self::DESKTOP_ONLY_ROUTES];

    /**
     * O que a folha "Mais" da barra inferior lista: os destinos da barra lateral que a barra inferior não mostra, a entrada de Configuração,
     * e Minha conta, só o que o usuário pode abrir. O tema e o "Sair" não são destinos: ficam na própria folha.
     *
     * @return list<NavItem>
     */
    public function more(User $user): array
    {
        $more = [];

        foreach ($this->primary($user) as $item) {
            if (! in_array($item->route, self::NOT_IN_MORE_ROUTES, true)) {
                $more[] = $item;
            }
        }

        $entry = $this->settingsEntry($user);

        if ($entry !== null) {
            $more[] = new NavItem('Configuração', $entry->route, $entry->gate, self::SECTION_CONFIGURACAO, '', 'cog-6-tooth', 'configuracoes.*');
        }

        $account = fn (string $label, string $route, string $icon, ?string $match = null): NavItem => new NavItem($label, $route, null, 'Minha conta', '', $icon, $match ?? $route);

        return [...$more, $account('Minha conta', 'profile.edit', 'user', 'profile.edit|security.edit|alerts.edit|appearance.edit')];
    }

    /** O item é a rota aberta (`match` aceita vários padrões de `routeIs()` separados por `|`). */
    public function isCurrent(NavItem $item): bool
    {
        return request()->routeIs(...explode('|', $item->match));
    }

    /**
     * Grupo → itens de Configuração que o usuário pode abrir (a navegação do hub).
     *
     * @return array<string, list<NavItem>>
     */
    public function settingsGroups(User $user): array
    {
        $groups = [];

        foreach ($this->settingsItems($user) as $item) {
            $groups[$item->group][] = $item;
        }

        return $groups;
    }

    /**
     * O menu de Minha conta (todo usuário abre; fora da lista de `items()` para não entrar na barra nem na busca).
     *
     * @return array<string, list<NavItem>>
     */
    public function accountGroups(): array
    {
        $item = fn (string $label, string $route, string $icon): NavItem => new NavItem($label, $route, null, 'Minha conta', 'Minha conta', $icon, $route);

        return ['Minha conta' => [
            $item('Perfil', 'profile.edit', 'user'),
            $item('Segurança', 'security.edit', 'shield-check'),
            $item('Aparência', 'appearance.edit', 'sun'),
            $item('Meus alertas', 'alerts.edit', 'bell'),
        ]];
    }

    /** Chave da sessão com a última tela de Configuração aberta (quem grava é o middleware `RememberSettingsPage`). */
    public const SETTINGS_MEMORY_KEY = 'nav.settings';

    /** Destino do item "Configuração" do menu: a última tela de Configuração aberta (`SETTINGS_MEMORY_KEY`), se a pessoa ainda a vê; senão a primeira que ela pode abrir; `null` se nenhuma. */
    public function settingsEntry(User $user): ?NavItem
    {
        $items = $this->settingsItems($user);
        $last = session(self::SETTINGS_MEMORY_KEY);

        foreach ($items as $item) {
            if ($item->route === $last) {
                return $item;
            }
        }

        return $items[0] ?? null;
    }

    /** A rota atual é de Configuração (inclui o retorno do Google, que não tem item próprio). A Automação tem item próprio na barra e não conta. */
    public function settingsActive(User $user): bool
    {
        foreach ($this->settingsItems($user) as $item) {
            if (request()->routeIs($item->match)) {
                return true;
            }
        }

        return false;
    }
}
