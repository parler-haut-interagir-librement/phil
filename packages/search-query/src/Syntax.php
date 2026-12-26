<?php

declare(strict_types=1);

namespace Phil\SearchQuery;

use Phil\SearchQuery\Exception\InvalidSyntax;
use Phil\SearchQuery\Reading\Plain;

/**
 * What a search box understands beside words, phrases and exclusions: the fields the application declares, and labels
 * between brackets if it asks for them.
 *
 * A name that is not declared is no filter: `Re: budget`, `12:30` and `https://example.org` stay the words they are.
 */
final readonly class Syntax
{
    public const int MAX_FIELDS = 50;

    /** The letters of the longest name, 64, once case folded: "ß" becomes "ss", and "ﬃ" three letters. */
    private const int MAX_COMPARED = 192;

    /** @var array<string, Field> each name, case folded, and its field */
    private array $names;

    /**
     * @param list<Field> $fields
     * @param bool        $labels whether `[name]`, `[name=value]` and `[name>5]` are read as labels
     */
    public function __construct(
        public array $fields = [],
        public bool $labels = false,
    ) {
        if (\count($fields) > self::MAX_FIELDS) {
            throw InvalidSyntax::because(\sprintf('A syntax has %d fields at most, %d given.', self::MAX_FIELDS, \count($fields)));
        }

        $names = [];

        foreach ($fields as $field) {
            foreach ([$field->name, ...$field->aliases] as $name) {
                $folded = Plain::fold($name);

                if (($names[$folded] ?? $field) !== $field) {
                    throw InvalidSyntax::because(\sprintf('Two fields are named "%s".', $name));
                }

                $names[$folded] = $field;
            }
        }

        $this->names = $names;
    }

    /**
     * The field a typed name leads to, whatever its case.
     */
    public function field(string $name): ?Field
    {
        return $this->names[Plain::fold($name)] ?? null;
    }

    /**
     * The declared name a mistyped one is close to, one or two letters apart; `null` when none is.
     */
    public function nearest(string $name): ?string
    {
        $folded = Plain::fold($name);
        $length = mb_strlen($folded, 'UTF-8');

        if ($length > self::MAX_COMPARED) {
            return null;
        }

        // levenshtein() counts bytes, and "é" has two: each letter of the name becomes one byte, any other letter one more.
        /** @var array<array-key, int<0, 191>> $letters */
        $letters = array_flip(mb_str_split($folded, 1, 'UTF-8'));
        $bytes = array_map(\chr(...), $letters);
        $typed = $this->bytes($folded, $bytes);
        $allowed = min(2, intdiv($length - 1, 2));
        $nearest = null;

        foreach (array_keys($this->names) as $known) {
            $distance = levenshtein($typed, $this->bytes($known, $bytes));

            if ($distance <= $allowed) {
                $allowed = $distance - 1;
                $nearest = $known;
            }
        }

        return $nearest;
    }

    /**
     * @param array<array-key, string> $bytes the byte of each letter
     */
    private function bytes(string $name, array $bytes): string
    {
        return implode('', array_map(static fn (string $letter): string => $bytes[$letter] ?? "\xFF", mb_str_split($name, 1, 'UTF-8')));
    }
}
