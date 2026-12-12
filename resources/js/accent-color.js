// Cor do sistema: quem escolhe em Empresa vê na hora; os demais, na próxima navegação (o <html> vem do servidor com o `data-accent`).
if (typeof window !== 'undefined') {
    window.addEventListener('accent-changed', (event) => {
        document.documentElement.dataset.accent = event.detail.palette;
        const claro = document.querySelector('meta[name="theme-color"][media="(prefers-color-scheme: light)"]');
        if (claro) claro.content = event.detail.themeColor;
    });
}
