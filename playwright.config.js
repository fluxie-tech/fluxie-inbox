import { defineConfig } from '@playwright/test';

const baseURL = 'http://127.0.0.1:8123';

// Vence o .env: banco de testes (apagado e semeado a cada rodada), fila que descarta os jobs e WAHA numa porta morta. Nenhuma mensagem sai.
const env = {
    APP_ENV: 'local',
    APP_DEBUG: 'false',
    APP_URL: baseURL,
    DB_DATABASE: 'fluxie_test',
    DB_URL: '',
    QUEUE_CONNECTION: 'null',
    BROADCAST_CONNECTION: 'null',
    CACHE_STORE: 'database',
    SESSION_DRIVER: 'database',
    CSP_MODE: 'enforce',
    LIVEWIRE_CSP_SAFE: 'true',
    WAHA_URL: 'http://127.0.0.1:9',
    WAHA_API_KEY: 'navegador',
};

// Um worker e nenhuma nova tentativa: os testes dividem o banco, e teste que só passa na segunda vez é defeito.
export default defineConfig({
    testDir: 'tests/navegador',
    forbidOnly: true,
    workers: 1,
    retries: 0,
    reporter: 'list',
    expect: { timeout: 15_000 }, // a primeira carga de cada tela compila as views
    use: { baseURL, trace: 'retain-on-failure' },
    projects: [
        { name: 'entrar', testMatch: 'entrar.setup.js' },
        { name: 'telas', dependencies: ['entrar'], use: { storageState: 'storage/framework/testing/navegador.json' } },
    ],
    // Sem o --no-reload, o `serve` só repassa ao servidor parte do env acima, e o .env venceria.
    webServer: {
        command: 'php artisan migrate:fresh --force --seed --seeder=AmbienteDeTesteSeeder && php artisan serve --no-reload --host=127.0.0.1 --port=8123',
        url: `${baseURL}/up`,
        env,
        timeout: 180_000,
        reuseExistingServer: false,
    },
});
