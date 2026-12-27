import { expect, test as setup } from '@playwright/test';

// Usuário do AmbienteDeTesteSeeder. A sessão gravada aqui serve às outras telas.
setup('entra com a senha certa e recusa a errada', async ({ page }) => {
    const entrar = async (senha) => {
        await page.getByLabel('E-mail').fill('dev@teste.local');
        await page.locator('input[name=password]').fill(senha);
        await page.getByRole('button', { name: 'Entrar', exact: true }).click();
    };

    await page.goto('/login');
    await entrar('errada');
    await expect(page.getByRole('alert')).toContainText('credenciais');

    await entrar('secret123');
    await expect(page).toHaveURL(/\/inbox/);
    await expect(page.getByRole('button', { name: /^Maria Souza, em atendimento/ })).toBeVisible();

    await page.context().storageState({ path: 'storage/framework/testing/navegador.json' });
});
