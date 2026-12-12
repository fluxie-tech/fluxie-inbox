<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Content-Security-Policy
    |--------------------------------------------------------------------------
    |
    | `enforce` bloqueia (padrão, validado no beta em 12/11/2026); `report-only` só registra as violações no console do
    | navegador (usar para testar uma política nova, ou em desenvolvimento com o Vite em modo `npm run dev`, que serve
    | scripts de outra origem); `off` não envia o cabeçalho. Voltar atrás em produção: `CSP_MODE=report-only` e reiniciar.
    |
    */

    'csp_mode' => env('CSP_MODE', 'enforce'),

    /*
    |--------------------------------------------------------------------------
    | Limites de requisição
    |--------------------------------------------------------------------------
    */

    /** Webhook do WAHA: só a requisição com assinatura inválida conta (por IP); a assinatura válida nunca é limitada. */
    'webhook_invalid_per_minute' => 60,

    /** Tentativas de login por hora para um mesmo e-mail, de qualquer IP (a regra de 5 por minuto por e-mail e IP segue valendo). */
    'login_per_hour_per_email' => (int) env('SECURITY_LOGIN_PER_HOUR', 20),

    /** Coletor de violações da CSP (`POST /csp-report`, sem login): relatórios por minuto por IP e tamanho máximo do corpo. */
    'csp_report_per_minute' => 30,

    'csp_report_max_bytes' => 16384,

    /** Teto global de violações gravadas por hora (todos os IPs); o excedente é descartado e o log avisa uma vez. */
    'csp_report_per_hour' => 200,

    /** Sinal de "último uso" (`POST /atividade`): por pessoa; o navegador manda no máximo um por minuto, o resto é folga para várias abas e aparelhos. */
    'activity_per_minute' => 6,

    'send_message_per_minute' => 30,

    /** Reagir, editar e apagar mensagem pelo painel: por usuário, junto (cada ação chama o WhatsApp). */
    'message_action_per_minute' => 30,

];
