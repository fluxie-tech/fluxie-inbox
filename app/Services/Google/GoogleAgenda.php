<?php

namespace App\Services\Google;

/** Os valores que o dono guardou na agenda do Google (só itens da fonte CONTACT; o perfil público da pessoa não conta). */
final readonly class GoogleAgenda
{
    /**
     * @param  list<string>  $addresses  todos os endereços da fonte CONTACT
     * @param  array{year: int, month: int, day: int}|null  $birthday  só com ano, mês e dia
     * @param  list<string>  $urls
     */
    public function __construct(
        public ?string $name = null,
        public ?string $email = null,
        public ?string $company = null,
        public ?string $jobTitle = null,
        public ?string $address = null,
        public array $addresses = [],
        public ?string $notes = null,
        public ?array $birthday = null,
        public array $urls = [],
    ) {}

    /** @param  array<mixed>  $data */
    public static function fromApi(array $data): self
    {
        return new self(
            self::first($data, 'names', ['displayName', 'unstructuredName']),
            self::first($data, 'emailAddresses', ['value']),
            self::first($data, 'organizations', ['name']),
            self::first($data, 'organizations', ['title']),
            self::first($data, 'addresses', ['formattedValue']),
            self::all($data, 'addresses', 'formattedValue'),
            self::first($data, 'biographies', ['value']),
            self::birthday($data),
            self::all($data, 'urls', 'value'),
        );
    }

    /**
     * Itens do campo vindos da fonte CONTACT (o que o dono editou na agenda), o principal primeiro.
     *
     * @param  array<mixed>  $data
     * @return list<array<mixed>>
     */
    private static function contactItems(array $data, string $field): array
    {
        $items = [];

        foreach (is_array($data[$field] ?? null) ? $data[$field] : [] as $item) {
            $metadata = is_array($item) && is_array($item['metadata'] ?? null) ? $item['metadata'] : [];
            $source = is_array($metadata['source'] ?? null) ? $metadata['source'] : [];

            if (is_array($item) && ($source['type'] ?? null) === 'CONTACT') {
                $items[] = $item;
            }
        }

        usort($items, fn (array $a, array $b): int => self::isPrimary($b) <=> self::isPrimary($a));

        return $items;
    }

    /** @param  array<mixed>  $item */
    private static function isPrimary(array $item): bool
    {
        return is_array($item['metadata'] ?? null) && ($item['metadata']['primary'] ?? false) === true;
    }

    /**
     * @param  array<mixed>  $data
     * @param  list<string>  $keys  chaves tentadas em ordem em cada item
     */
    private static function first(array $data, string $field, array $keys): ?string
    {
        foreach (self::contactItems($data, $field) as $item) {
            foreach ($keys as $key) {
                if (is_string($item[$key] ?? null) && $item[$key] !== '') {
                    return $item[$key];
                }
            }
        }

        return null;
    }

    /**
     * @param  array<mixed>  $data
     * @return list<string>
     */
    private static function all(array $data, string $field, string $key): array
    {
        $values = [];

        foreach (self::contactItems($data, $field) as $item) {
            if (is_string($item[$key] ?? null) && $item[$key] !== '') {
                $values[] = $item[$key];
            }
        }

        return $values;
    }

    /**
     * @param  array<mixed>  $data
     * @return array{year: int, month: int, day: int}|null
     */
    private static function birthday(array $data): ?array
    {
        foreach (self::contactItems($data, 'birthdays') as $item) {
            $date = is_array($item['date'] ?? null) ? $item['date'] : [];

            if (is_int($date['year'] ?? null) && is_int($date['month'] ?? null) && is_int($date['day'] ?? null)) {
                return ['year' => $date['year'], 'month' => $date['month'], 'day' => $date['day']];
            }
        }

        return null;
    }
}
