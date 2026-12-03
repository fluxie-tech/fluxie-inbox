// O sendRequest do Livewire só protege o fetch() com try; o response.text() fica fora, e um corpo cortado
// deixa o pedido pendurado para sempre (a conversa congela). Lendo o corpo aqui dentro, a falha vira
// rejeição do fetch e cai no catch do Livewire (failure + finish).
// shortcut: tirar quando o Livewire ler o corpo dentro do try do sendRequest.
const NO_BODY = [101, 204, 205, 304];

export function guardLivewireFetch(fetchImpl) {
    return async function (input, init) {
        const response = await fetchImpl(input, init);

        if (new Headers(init?.headers).get('X-Livewire') !== '1' || response.headers.has('X-Livewire-Stream')) {
            return response;
        }

        const text = await response.text();
        const guarded = new Response(NO_BODY.includes(response.status) ? null : text, {
            status: response.status,
            statusText: response.statusText,
            headers: response.headers,
        });

        // new Response zera os dois, e o sendRequest os usa para tratar redirect.
        Object.defineProperty(guarded, 'url', { value: response.url });
        Object.defineProperty(guarded, 'redirected', { value: response.redirected });

        return guarded;
    };
}

if (typeof window !== 'undefined' && window.fetch) {
    window.fetch = guardLivewireFetch(window.fetch.bind(window));
}
