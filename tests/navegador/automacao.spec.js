import { expect, test } from '@playwright/test';

test('cria uma automação, edita um bloco e publica', async ({ page }) => {
    await page.goto('/automacao');
    await page.getByRole('button', { name: 'Nova automação' }).click();
    await page.getByLabel('Nome', { exact: true }).fill('Plantão');
    await page.getByRole('radio', { name: /^Atendimento padrão/ }).check();
    await page.getByRole('button', { name: 'Criar', exact: true }).click();

    await page.getByRole('listitem').filter({ hasText: 'Plantão' }).getByRole('link', { name: 'Editar' }).click();
    await expect(page.getByRole('heading', { name: 'Plantão' })).toBeVisible();

    await page.getByTestId('node').filter({ hasText: 'Bem-vindo' }).first().click();
    await page.getByLabel('Texto', { exact: true }).fill('Oi! Aqui é o plantão.');
    await expect(page.getByTestId('node').filter({ hasText: 'Aqui é o plantão' })).toBeVisible();

    await page.getByRole('button', { name: 'Publicar' }).click();
    await expect(page.getByText('Versão 1 publicada.')).toBeVisible();

    await page.reload();
    await expect(page.getByTestId('node').filter({ hasText: 'Aqui é o plantão' })).toBeVisible();
});
