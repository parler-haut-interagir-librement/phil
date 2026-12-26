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
        $allowed = min(2, intdiv(mb_strlen($folded) - 1, 2));
        $nearest = null;

        foreach (array_keys($this->names) as $known) {
            $distance = levenshtein($folded, $known);

            if ($distance <= $allowed) {
                $allowed = $distance - 1;
                $nearest = $known;
            }
        }

        return $nearest;
    }
}
