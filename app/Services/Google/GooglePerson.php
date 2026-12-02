<?php

namespace App\Services\Google;

/** O que o app precisa saber de um contato do Google: identidade, `etag` da fonte CONTACT e os telefones/e-mails dele. */
final readonly class GooglePerson
{
    public ?string $name;

    public ?string $email;

    public ?string $company;

    public ?string $jobTitle;

    public ?string $address;

    /** @var list<string> */
    public array $addresses;

    public ?string $notes;

    /** @var array{year: int, month: int, day: int}|null */
    public ?array $birthday;

    /** @var list<array<string, string>> */
    public array $emailEntries;

    /** @var list<array<string, string>> */
    public array $addressEntries;

    /** @var list<array<string, string>> */
    public array $urlEntries;

    /** @var list<string> */
    public array $urls;

    /**
     * @param  list<string>  $phones  forma canônica (+E.164) quando o Google a traz
     * @param  list<string>  $emails
     * @param  list<string>  $sources  tipos de fonte que o Google informou (CONTACT, PROFILE...), para explicar um `etag` ausente
     * @param  string  $sourceId  `id` da fonte CONTACT, que o Google exige junto do `etag` para saber qual fonte se atualiza
     * @param  list<array{value: string, type?: string}>  $phoneEntries  os telefones da fonte CONTACT como o Google os guarda (valor e tipo), para devolvê-los intactos numa atualização
     * @param  GoogleAgenda  $agenda  o que o dono guardou na agenda (fonte CONTACT), copiado para as propriedades abaixo
     */
    public function __construct(
        public string $resourceName,
        public string $etag,
        public array $phones,
        public array $emails,
        public array $sources = [],
        public string $sourceId = '',
        public array $phoneEntries = [],
        GoogleAgenda $agenda = new GoogleAgenda,
    ) {
        $this->name = $agenda->name;
        $this->email = $agenda->email;
        $this->company = $agenda->company;
        $this->jobTitle = $agenda->jobTitle;
        $this->address = $agenda->address;
        $this->addresses = $agenda->addresses;
        $this->notes = $agenda->notes;
        $this->birthday = $agenda->birthday;
        $this->urls = $agenda->urls;
        $this->emailEntries = $agenda->entries['emailAddresses'] ?? [];
        $this->addressEntries = $agenda->entries['addresses'] ?? [];
        $this->urlEntries = $agenda->entries['urls'] ?? [];
    }

    /** Lê uma `Person` da resposta do People API; sem `resourceName` a resposta é inútil. */
    public static function fromApi(mixed $data): self
    {
        $resourceName = is_array($data) ? ($data['resourceName'] ?? null) : null;

        if (! is_string($resourceName) || $resourceName === '') {
            throw new GooglePeopleException('invalid_response');
        }

        $source = self::contactSource($data);

        return new self(
            $resourceName,
            is_string($source['etag'] ?? null) ? $source['etag'] : '',
            self::valuesOf($data, 'phoneNumbers', true),
            self::valuesOf($data, 'emailAddresses', false),
            self::sourceTypes($data),
            is_string($source['id'] ?? null) ? $source['id'] : '',
            self::phoneEntries($data),
            GoogleAgenda::fromApi($data),
        );
    }

    /**
     * @param  array<mixed>  $data
     * @return list<array{value: string, type?: string}>
     */
    private static function phoneEntries(array $data): array
    {
        $entries = [];

        foreach (is_array($data['phoneNumbers'] ?? null) ? $data['phoneNumbers'] : [] as $item) {
            $value = is_array($item) ? ($item['value'] ?? $item['canonicalForm'] ?? null) : null;

            if (is_array($item) && self::isContactItem($item) && is_string($value) && $value !== '') {
                $entries[] = ['value' => $value] + (is_string($item['type'] ?? null) && $item['type'] !== '' ? ['type' => $item['type']] : []);
            }
        }

        return $entries;
    }

    /**
     * Só o que é do contato (fonte CONTACT) volta ao Google; o telefone do perfil de outra pessoa nunca é copiado.
     *
     * @param  array<mixed>  $item
     */
    private static function isContactItem(array $item): bool
    {
        $metadata = is_array($item['metadata'] ?? null) ? $item['metadata'] : [];
        $source = is_array($metadata['source'] ?? null) ? $metadata['source'] : [];

        return ! is_string($source['type'] ?? null) || $source['type'] === 'CONTACT';
    }

    /**
     * @param  array<mixed>  $data
     * @return list<string>
     */
    private static function sourceTypes(array $data): array
    {
        $metadata = is_array($data['metadata'] ?? null) ? $data['metadata'] : [];
        $types = [];

        foreach (is_array($metadata['sources'] ?? null) ? $metadata['sources'] : [] as $source) {
            if (is_array($source) && is_string($source['type'] ?? null)) {
                $types[] = $source['type'];
            }
        }

        return $types;
    }

    /**
     * A fonte CONTACT da pessoa (`type`, `id`, `etag`). O `etag` do topo da pessoa é de outro recurso e não serve para
     * atualizar um contato: sem a fonte CONTACT o `etag` fica vazio e quem atualiza relê o contato.
     *
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private static function contactSource(array $data): array
    {
        $metadata = is_array($data['metadata'] ?? null) ? $data['metadata'] : [];

        foreach (is_array($metadata['sources'] ?? null) ? $metadata['sources'] : [] as $source) {
            if (is_array($source) && ($source['type'] ?? null) === 'CONTACT') {
                return $source;
            }
        }

        return [];
    }

    /**
     * @param  array<mixed>  $data
     * @return list<string>
     */
    private static function valuesOf(array $data, string $field, bool $canonical): array
    {
        $values = [];

        foreach (is_array($data[$field] ?? null) ? $data[$field] : [] as $item) {
            $value = is_array($item) ? ($canonical && is_string($item['canonicalForm'] ?? null) ? $item['canonicalForm'] : ($item['value'] ?? null)) : null;

            if (is_string($value) && $value !== '') {
                $values[] = $value;
            }
        }

        return $values;
    }
}
