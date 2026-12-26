<?php

declare(strict_types=1);

namespace Phil\SearchQuery;

use Phil\SearchQuery\Exception\InvalidSyntax;
use Phil\SearchQuery\Reading\Plain;
use Phil\SearchQuery\Value\DateRange;
use Phil\SearchQuery\Value\FilterValue;
use Phil\SearchQuery\Value\FlagValue;
use Phil\SearchQuery\Value\NumberRange;
use Phil\SearchQuery\Value\TextValue;

/**
 * A field people may filter on, as the application declares it: `type:page`.
 *
 * The name is the one the application reads; other names, in the languages of its readers, lead to the same field. Accents
 * are kept in one code point when there is one (NFC), in names and choices alike.
 */
final readonly class Field
{
    public const int MAX_ALIASES = 20;

    public const int MAX_CHOICES = 500;

    /**
     * @param list<string>             $aliases
     * @param array<array-key, string> $choices each spelling, case folded, and the value it stands for
     */
    private function __construct(
        public string $name,
        public FieldKind $kind,
        public array $aliases = [],
        private array $choices = [],
        public bool $single = false,
    ) {
        if (1 !== preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $name)) {
            throw InvalidSyntax::because(\sprintf('A field is 1 to 64 lower-case letters, digits or "_", starting with a letter; "%s" is not.', $name));
        }
    }

    public static function text(string $name): self
    {
        return new self($name, FieldKind::Text);
    }

    /**
     * @param list<string> $values the values a filter may have, read whatever their case
     */
    public static function choice(string $name, array $values): self
    {
        if ([] === $values) {
            throw InvalidSyntax::because(\sprintf('The field "%s" has no value to choose.', $name));
        }

        return new self($name, FieldKind::Choice, choices: self::spellings($name, [], array_combine($values, $values)));
    }

    public static function flag(string $name): self
    {
        return new self($name, FieldKind::Flag);
    }

    public static function number(string $name): self
    {
        return new self($name, FieldKind::Number);
    }

    public static function date(string $name): self
    {
        return new self($name, FieldKind::Date);
    }

    public static function path(string $name): self
    {
        return new self($name, FieldKind::Path);
    }

    /**
     * The same field, with other names people may type: letters of any language, digits, "_" and "-".
     */
    public function named(string ...$aliases): self
    {
        $all = array_values(array_unique([...$this->aliases, ...array_map(Plain::composed(...), $aliases)]));

        if (\count($all) > self::MAX_ALIASES) {
            throw InvalidSyntax::because(\sprintf('A field has %d other names at most; "%s" has %d.', self::MAX_ALIASES, $this->name, \count($all)));
        }

        foreach ($all as $alias) {
            if (1 !== preg_match('/^\p{L}[\p{L}\p{M}\p{N}_-]{0,63}$/Du', $alias)) {
                throw InvalidSyntax::because(\sprintf('Another name of the field "%s" is 1 to 64 letters, digits, "_" or "-", starting with a letter.', $this->name));
            }
        }

        return new self($this->name, $this->kind, $all, $this->choices, $this->single);
    }

    /**
     * The same field, with other spellings of its choices: `['chapitre' => 'chapter']`.
     *
     * @param array<array-key, string> $spellings each spelling and the value it stands for
     */
    public function spelled(array $spellings): self
    {
        foreach ($spellings as $value) {
            if (!\in_array(Plain::composed($value), $this->choices, true)) {
                throw InvalidSyntax::because(\sprintf('"%s" is not a choice of the field "%s".', $value, $this->name));
            }
        }

        return new self($this->name, $this->kind, $this->aliases, self::spellings($this->name, $this->choices, $spellings), $this->single);
    }

    /**
     * The same field, given once with one value and never excluded: an option of the search, such as its order.
     */
    public function single(): self
    {
        return new self($this->name, $this->kind, $this->aliases, $this->choices, true);
    }

    /**
     * The values to choose from, in the order declared; none unless the field is a choice.
     *
     * @return list<string>
     */
    public function choices(): array
    {
        return array_values(array_unique($this->choices));
    }

    /**
     * The value a spelling stands for, `null` when it is none of the choices.
     */
    public function choiceSpelled(string $spelling): ?string
    {
        return $this->choices[Plain::fold($spelling)] ?? null;
    }

    /**
     * How many values one filter on this field may have, within a limit.
     */
    public function maxValues(int $limit): int
    {
        return $this->single || FieldKind::Flag === $this->kind ? 1 : $limit;
    }

    /**
     * Whether a value is one a filter on this field may have.
     */
    public function accepts(FilterValue $value): bool
    {
        return match ($this->kind) {
            FieldKind::Text => $value instanceof TextValue,
            FieldKind::Choice => $value instanceof TextValue && \in_array($value->text, $this->choices, true),
            FieldKind::Path => $value instanceof TextValue && Plain::path($value->text) === $value->text,
            FieldKind::Flag => $value instanceof FlagValue,
            FieldKind::Number => $value instanceof NumberRange,
            FieldKind::Date => $value instanceof DateRange,
        };
    }

    /**
     * @param array<array-key, string> $known
     * @param array<array-key, string> $added
     *
     * @return array<array-key, string>
     */
    private static function spellings(string $name, array $known, array $added): array
    {
        foreach ($added as $spelling => $value) {
            $spelling = Plain::composed((string) $spelling);
            $value = Plain::composed($value);
            $folded = Plain::fold($spelling);

            if (!Plain::isPlain($spelling)) {
                throw InvalidSyntax::because(\sprintf('A choice of the field "%s" is a text of 1 to %d characters, without spaces around it.', $name, ParserLimits::MAX_VALUE_CHARACTERS));
            }

            if (($known[$folded] ?? $value) !== $value) {
                throw InvalidSyntax::because(\sprintf('"%s" stands for two choices of the field "%s".', $spelling, $name));
            }

            $known[$folded] = $value;
        }

        if (\count($known) > self::MAX_CHOICES) {
            throw InvalidSyntax::because(\sprintf('A field has %d choices at most, their spellings counted; "%s" has %d.', self::MAX_CHOICES, $name, \count($known)));
        }

        return $known;
    }
}
