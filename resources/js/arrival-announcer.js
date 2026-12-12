// Mensagem nova do cliente na conversa aberta: anuncia ao leitor de tela (WCAG 4.1.3). Só o aviso, sem o texto: quem quiser
// lê a bolha. Ouve o mesmo canal privado do ticket que o Livewire já assina; ao sair da conversa, tira só este ouvinte.

document.addEventListener('alpine:init', () => {
    window.Alpine.data('arrivalAnnouncer', (ticketId) => ({
        text: '',
        channel: null,
        handler: null,

        init() {
            this.channel = window.Echo?.private(`ticket.${ticketId}`) ?? null;
            this.handler = (event) => {
                if (event.direction !== 'in') return;

                // Esvazia antes: o mesmo texto duas vezes seguidas não seria anunciado de novo.
                this.text = '';
                setTimeout(() => (this.text = 'Nova mensagem do cliente'), 100);
            };
            this.channel?.listen('.message.created', this.handler);
        },

        destroy() {
            this.channel?.stopListening('.message.created', this.handler);
        },
    }));
});
