import { expect, test } from '@playwright/test';

test.beforeEach(async ({ page }) => {
    await page.goto('/inbox');
    await page.getByRole('button', { name: /^Maria Souza, em atendimento/ }).click();
    await expect(page.locator('[data-bubble]').filter({ hasText: 'o pedido 4521 ainda não chegou' })).toBeVisible();
});

test('responde o cliente e a resposta continua lá depois de recarregar', async ({ page }) => {
    const resposta = page.locator('[data-bubble]').filter({ hasText: 'Seu pedido chega amanhã cedo.' });

    await page.getByRole('textbox', { name: 'Mensagem' }).fill('Seu pedido chega amanhã cedo.');
    await page.getByRole('button', { name: 'Enviar', exact: true }).click();
    await expect(resposta).toHaveCount(1);
    await expect(page.getByRole('textbox', { name: 'Mensagem' })).toHaveValue('');

    await page.reload();
    await expect(resposta).toHaveCount(1);
});

test('trocar de conversa que falha tira a espera e volta à conversa que estava aberta', async ({ page }) => {
    await page.route(/livewire.*\/update/, (route) => route.abort());
    await page.getByRole('button', { name: /^Cliente da Conversa Longa, em atendimento/ }).click();

    await expect(page.locator('#conversa [data-pending-skeleton]')).toBeHidden();
    await expect(page.locator('#conversa')).not.toHaveAttribute('data-pending');
    await expect(page.getByRole('button', { name: /^Maria Souza, em atendimento/ })).toHaveAttribute('aria-current', 'true');
});

test('trocar de conversa mostra a espera até a resposta chegar', async ({ page }) => {
    const outra = page.getByRole('button', { name: /^Cliente da Conversa Longa, em atendimento/ });
    const esqueleto = page.locator('#conversa [data-pending-skeleton]');
    let responder;
    const resposta = new Promise((resolve) => { responder = resolve; });

    await page.route(/livewire.*\/update/, async (route) => { await resposta; await route.continue(); });
    await outra.click();
    // Opacidade cheia: o esqueleto que só pisca enquanto some também conta como visível.
    await expect(esqueleto).toHaveCSS('opacity', '1');
    await expect(esqueleto).toBeVisible();
    await expect(outra).toHaveAttribute('aria-current', 'true');
    await expect(page.locator('#conversa').getByTestId('wait-name')).toHaveText('Cliente da Conversa Longa');
    await expect(page.locator('#ticket-details').getByTestId('wait-name')).toHaveText('Cliente da Conversa Longa');

    responder();
    await expect(esqueleto).toBeHidden();
    await expect(page.getByTestId('header-title')).toContainText('Cliente da Conversa Longa');
});

test('a primeira conversa já mostra o painel da direita na espera, com o nome do cliente', async ({ page }) => {
    let responder;
    const resposta = new Promise((resolve) => { responder = resolve; });

    await page.goto('/inbox');
    await page.route(/livewire.*\/update/, async (route) => { await resposta; await route.continue(); });
    await page.getByRole('button', { name: /^Maria Souza, em atendimento/ }).click();
    await expect(page.getByTestId('details-wait').getByTestId('wait-name')).toHaveText('Maria Souza');
    await expect(page.getByTestId('details-wait')).toBeVisible();

    responder();
    await expect(page.locator('#ticket-details')).toBeVisible();
    await expect(page.getByTestId('details-wait')).toHaveCount(0);
});

// Conta as animações começadas e terminadas pela biblioteca (evento `asciireveal`).
const contarDecodificacao = (page) => page.evaluate(() => {
    window.decodificou = { comecou: 0, terminou: 0 };
    document.addEventListener('asciireveal', ({ detail }) => { window.decodificou[detail.active ? 'comecou' : 'terminou'] += 1; });
});

test('a conversa aberta chega decodificando, sem mostrar o texto pronto antes, e termina com ele à vista', async ({ page }) => {
    await contarDecodificacao(page);
    // Quadro a quadro: a conversa nova na tela com o texto à vista antes de o efeito começar é o "aparece, apaga e decodifica".
    await page.evaluate(() => {
        const nova = () => document.querySelector('[data-testid="header-title"]').textContent.includes('Cliente da Conversa Longa');
        window.prontoAntes = 0;
        const quadro = () => {
            if (window.decodificou.comecou) return;
            const texto = nova() && document.querySelector('[data-decode] .bubble p, [data-decode] .bubble span');
            if (texto && getComputedStyle(texto).webkitTextFillColor !== 'rgba(0, 0, 0, 0)') window.prontoAntes += 1;
            requestAnimationFrame(quadro);
        };
        requestAnimationFrame(quadro);
    });
    await page.getByRole('button', { name: /^Cliente da Conversa Longa, em atendimento/ }).click();

    await expect.poll(() => page.evaluate(() => window.decodificou)).toEqual({ comecou: 1, terminou: 1 });
    expect(await page.evaluate(() => window.prontoAntes)).toBe(0);
    await expect(page.locator('html')).not.toHaveAttribute('data-decode-hold');
    await expect(page.locator('#conversa [data-ar-t]')).toHaveCount(0);
    await expect(page.locator('[data-decode-layer] canvas')).toHaveCount(0);
});

test('em computador lento a conversa aparece direto, sem o efeito', async ({ page }) => {
    await contarDecodificacao(page);
    // Trava a página entre a resposta e a conversa na tela, como um computador lento montando a lista.
    await page.evaluate(() => new MutationObserver(() => {
        if (! document.documentElement.hasAttribute('data-decode-hold')) return;
        const fim = performance.now() + 600;
        while (performance.now() < fim);
        window.travou = true;
    }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-decode-hold'] }));
    await page.getByRole('button', { name: /^Cliente da Conversa Longa, em atendimento/ }).click();

    await expect(page.getByTestId('header-title')).toContainText('Cliente da Conversa Longa');
    await expect(page.locator('html')).not.toHaveAttribute('data-decode-hold');
    expect(await page.evaluate(() => [window.travou, window.decodificou.comecou])).toEqual([true, 0]);
});

test('abrir outra conversa no meio do efeito não apaga o desenho da nova', async ({ page }) => {
    const desenhos = await page.evaluate(() => new Promise((resolve) => {
        // Como entre conversas da mesma altura: mudança de altura faria a biblioteca encerrar o primeiro efeito sozinha.
        window.ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };
        const abrir = (nome) => document.querySelector(`.queue-card[aria-label^="${nome}"]`).click();
        let comecou = 0;

        document.addEventListener('asciireveal', ({ detail }) => {
            if (! detail.active) return;
            comecou += 1;
            if (comecou === 1) {
                window.requestAnimationFrame = () => 0; // o primeiro efeito fica no meio
                abrir('Maria Souza');
            } else {
                setTimeout(() => resolve(document.querySelectorAll('[data-decode-layer] canvas').length), 0);
            }
        });
        abrir('Cliente da Conversa Longa');
    }));

    expect(desenhos).toBeGreaterThan(0);
});

test('sem canvas o texto da conversa aparece mesmo assim', async ({ page }) => {
    await page.evaluate(() => { HTMLCanvasElement.prototype.getContext = () => null; });
    await page.getByRole('button', { name: /^Cliente da Conversa Longa, em atendimento/ }).click();

    await expect(page.getByTestId('header-title')).toContainText('Cliente da Conversa Longa');
    await expect(page.locator('#conversa [data-pending-skeleton]')).toBeHidden();
    await expect(page.locator('#conversa [data-ar-t]')).toHaveCount(0);
});

// Por último: a conversa sai das mãos de quem está logado.
test('transfere a conversa para outro setor', async ({ page }) => {
    await page.getByTestId('header-transfer').click();

    const janela = page.getByRole('dialog', { name: 'Transferir conversa' });

    await janela.getByRole('radio', { name: 'Financeiro' }).check();
    await janela.getByRole('button', { name: 'Transferir', exact: true }).click();
    await expect(page.getByText('Transferido para Financeiro')).toBeVisible();
    await expect(page.getByRole('button', { name: /^Maria Souza, em atendimento/ })).toHaveCount(0);
});
