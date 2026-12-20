<?php

declare(strict_types=1);

namespace App\Services\Update;

use function ctype_digit;
use function explode;
use function implode;
use function preg_match;
use function strlen;
use function trim;

/** SemVer 2.0 (precedência); metadado de build (`+…`) é ignorado. */
final readonly class Version
{
    private const PATTERN = '/^v?(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(?:-((?:0|[1-9]\d*|\d*[A-Za-z-][0-9A-Za-z-]*)(?:\.(?:0|[1-9]\d*|\d*[A-Za-z-][0-9A-Za-z-]*))*))?(?:\+[0-9A-Za-z.-]+)?$/';

    /** @var list<int> */
    private array $core;

    /** @param  list<string>  $pre */
    private function __construct(int $major, int $minor, int $patch, private array $pre)
    {
        $this->core = [$major, $minor, $patch];
    }

    public static function parse(string $text): ?self
    {
        if (! preg_match(self::PATTERN, trim($text), $m)) {
            return null;
        }

        return new self((int) $m[1], (int) $m[2], (int) $m[3], isset($m[4]) ? explode('.', $m[4]) : []);
    }

    public function greaterThan(self $other): bool
    {
        $byCore = $this->core <=> $other->core;
        if ($byCore !== 0) {
            return $byCore === 1;
        }
        if (! $this->pre || ! $other->pre) {
            return ! $this->pre && $other->pre; // sem pré-release é maior
        }
        foreach ($this->pre as $i => $a) {
            $b = $other->pre[$i] ?? null;
            if ($b === null) {
                return true; // mais identificadores vence
            }
            if ($a !== $b) {
                return self::identifierGreater($a, $b);
            }
        }

        return false;
    }

    /** Números sem estouro de int (mais longo vence, igual compara por texto); número antes de texto; texto por ordem de bytes. */
    private static function identifierGreater(string $a, string $b): bool
    {
        $na = ctype_digit($a);
        $nb = ctype_digit($b);
        if ($na && $nb) {
            return (strlen($a) <=> strlen($b) ?: self::compareText($a, $b)) === 1;
        }

        return $na === $nb ? self::compareText($a, $b) === 1 : $nb;
    }

    /** -1, 0 ou 1, sempre como texto: sem a letra na frente, o PHP compararia "1e1" e "10" como números. */
    private static function compareText(string $a, string $b): int
    {
        return "v{$a}" <=> "v{$b}";
    }

    public function __toString(): string
    {
        return implode('.', $this->core).($this->pre ? '-'.implode('.', $this->pre) : '');
    }
}
