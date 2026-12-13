// Mesmas classes Unicode de Illuminate\Validation\Rules\Password (o teste compara com o validador do Laravel).
const checks = {
    min: (password, min) => [...password].length >= min,
    mixedCase: (password) => /(\p{Ll}+.*\p{Lu})|(\p{Lu}+.*\p{Ll})/u.test(password),
    letters: (password) => /\p{L}/u.test(password),
    numbers: (password) => /\p{N}/u.test(password),
    symbols: (password) => /\p{Z}|\p{S}|\p{P}/u.test(password),
};

/** rules: o que `PasswordRequirements::current()` devolve, ex.: { min: 12, mixedCase: true }. Devolve as chaves atendidas. */
export function metRequirements(password, rules) {
    return Object.entries(rules)
        .filter(([key, value]) => checks[key](password, value))
        .map(([key]) => key);
}
