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

// Por último: a conversa sai das mãos de quem está logado.
test('transfere a conversa para outro setor', async ({ page }) => {
    await page.getByTestId('header-transfer').click();

    const janela = page.getByRole('dialog', { name: 'Transferir conversa' });

    await janela.getByRole('radio', { name: 'Financeiro' }).check();
    await janela.getByRole('button', { name: 'Transferir', exact: true }).click();
    await expect(page.getByText('Transferido para Financeiro')).toBeVisible();
    await expect(page.getByRole('button', { name: /^Maria Souza, em atendimento/ })).toHaveCount(0);
});
