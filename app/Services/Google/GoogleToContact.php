<?php

namespace App\Services\Google;

use App\Events\ContactUpdated;
use App\Models\Contact;
use App\Support\ContactFieldRules;
use App\Support\PhoneFormat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

use function array_filter;
use function array_slice;
use function in_array;
use function is_string;
use function mb_substr;
use function sprintf;
use function str_starts_with;
use function trim;

/**
 * Traz o cadastro do Google para a ficha. Automático (`$overwrite = false`): o nome só se o contato não foi editado, e os demais
 * campos só onde o app está vazio. Botão (`$overwrite = true`): todo valor não nulo do Google substitui. Valor inválido pelas
 * regras da ficha é ignorado (o nome só é cortado em 120). Gravar não deixa o contato pendente de envio ao Google.
 */
class GoogleToContact
{
    private const NAME_LIMIT = 120;

    /** Coluna => chave do formulário (`ContactFieldRules`). */
    private const FIELDS = [
        'phone2' => 'phone2', 'email' => 'email', 'company' => 'company', 'job_title' => 'jobTitle',
        'address' => 'address', 'notes' => 'notes', 'birthday' => 'birthday', 'urls' => 'urls',
    ];

    /**
     * @return array<string, array{0: mixed, 1: mixed}> campo => [antes, depois]
     */
    public function apply(Contact $contact, GooglePerson $person, bool $overwrite): array
    {
        return DB::transaction(function () use ($contact, $person, $overwrite): array {
            $locked = Contact::query()->lockForUpdate()->findOrFail($contact->id);
            [$changes, $attributes] = $this->plan($locked, $person, $overwrite);

            $now = now();
            $inSync = $locked->google_synced_at !== null && $locked->updated_at !== null && $locked->updated_at->lte($locked->google_synced_at);
            // Em dia continua em dia (os dois no mesmo instante); com edição esperando envio, `google_synced_at` não é tocado.
            $stamps = $inSync ? ['google_synced_at' => $now, 'updated_at' => $now] : [];

            // Sem evento: o gancho de `Contact` empurraria `updated_at` 1 s à frente se os dois instantes já fossem iguais ao de agora.
            $locked->forceFill($attributes + ['google_pulled_at' => $now] + $stamps)->saveQuietly();
            $contact->setRawAttributes($locked->getAttributes(), true);

            // `saveQuietly` não passa pelo gancho do modelo: o aviso às telas é explícito, só se algo visível mudou.
            if ($changes !== []) {
                ContactUpdated::dispatch($contact->id);
            }

            return $changes;
        });
    }

    /**
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    public function diff(Contact $contact, GooglePerson $person, bool $overwrite): array
    {
        return $this->plan($contact, $person, $overwrite)[0];
    }

    /**
     * @return array{0: array<string, array{0: mixed, 1: mixed}>, 1: array<string, mixed>} mudanças e colunas a gravar
     */
    private function plan(Contact $contact, GooglePerson $person, bool $overwrite): array
    {
        [$changes, $attributes] = $this->namePlan($contact, $person, $overwrite);

        foreach ($this->values($contact, $person) as $column => $value) {
            $current = $column === 'birthday' ? $contact->birthday?->toDateString() : $contact->{$column};

            if ($value !== $current && ($overwrite || $current === null || $current === '' || $current === [])) {
                $changes[$column] = [$current, $value];
                $attributes[$column] = $value;
            }
        }

        return [$changes, $attributes];
    }

    /**
     * @return array{0: array<string, array{0: mixed, 1: mixed}>, 1: array<string, mixed>}
     */
    private function namePlan(Contact $contact, GooglePerson $person, bool $overwrite): array
    {
        $name = mb_substr(trim((string) $person->name), 0, self::NAME_LIMIT);

        if ($name === '' || ! $this->valid('name', $name) || (! $overwrite && $contact->edited_at !== null)) {
            return [[], []];
        }

        return [$name === $contact->name ? [] : ['name' => [$contact->name, $name]], ['name' => $name, 'name_source' => 'google']];
    }

    /**
     * Os valores do Google que passam nas regras da ficha, por coluna.
     *
     * @return array<string, mixed>
     */
    private function values(Contact $contact, GooglePerson $person): array
    {
        $birthday = $person->birthday === null ? null : sprintf('%04d-%02d-%02d', $person->birthday['year'], $person->birthday['month'], $person->birthday['day']);
        $candidates = [
            'phone2' => $this->secondPhone($contact, $person),
            'email' => $person->email,
            'company' => $person->company,
            'job_title' => $person->jobTitle,
            'address' => $person->address,
            'notes' => $person->notes,
            'birthday' => $birthday,
            'urls' => $this->urls($person),
        ];
        $values = [];

        foreach (self::FIELDS as $column => $key) {
            $value = is_string($candidates[$column]) ? trim($candidates[$column]) : $candidates[$column];

            if ($value !== null && $value !== '' && $this->valid($key, $value)) {
                $values[$column] = $value;
            }
        }

        return $values;
    }

    private function secondPhone(Contact $contact, GooglePerson $person): ?string
    {
        $variants = PhoneFormat::variants((string) $contact->wa_id);

        foreach ($person->phoneEntries as $entry) {
            $waId = PhoneFormat::toWaId($entry['value']);

            if ($waId !== null && ! in_array($waId, $variants, true)) {
                return $entry['value'];
            }
        }

        return null;
    }

    /**
     * Cada site é validado sozinho: o inválido sai e os bons ficam, até o máximo da ficha.
     *
     * @return list<string>|null
     */
    private function urls(GooglePerson $person): ?array
    {
        $good = [];

        foreach ($person->urls as $url) {
            $url = trim($url);

            if ($url !== '' && $this->valid('urls', [$url])) {
                $good[] = $url;
            }
        }

        return $good === [] ? null : array_slice($good, 0, ContactFieldRules::MAX_URLS);
    }

    private function valid(string $key, mixed $value): bool
    {
        $rules = ContactFieldRules::all();
        $subset = array_filter($rules, fn (string $rule): bool => $rule === $key || str_starts_with($rule, $key.'.'), ARRAY_FILTER_USE_KEY);

        return ! Validator::make([$key => $value], $subset)->fails();
    }
}
