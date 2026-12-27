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

    responder();
    await expect(esqueleto).toBeHidden();
    await expect(page.getByTestId('header-title')).toContainText('Cliente da Conversa Longa');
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
