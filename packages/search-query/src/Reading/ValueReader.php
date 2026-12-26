<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Reading;

use DateTimeInterface;
use Phil\SearchQuery\Field;
use Phil\SearchQuery\FieldKind;
use Phil\SearchQuery\ParserLimits;
use Phil\SearchQuery\ProblemKind;
use Phil\SearchQuery\Value\FilterValue;
use Phil\SearchQuery\Value\FlagValue;
use Phil\SearchQuery\Value\TextValue;

/**
 * The values of a filter, after its colon, separated by commas.
 *
 * @internal
 */
final readonly class ValueReader
{
    private const string BARE = '[^'.Plain::SPACE.','.Quotes::OPENING.Quotes::CLOSING.']+';

    private const array ON = ['yes', 'true', 'on', '1', 'oui', 'vrai'];

    private const array OFF = ['no', 'false', 'off', '0', 'non', 'faux'];

    /** How many choices a message names. */
    private const int CHOICES_NAMED = 10;

    public function __construct(
        private Cursor $cursor,
        private ParserLimits $limits,
        private ?DateTimeInterface $now,
    ) {
    }

    /**
     * The values that could be read; each other is reported.
     *
     * @param string $typedName the name the person typed, for the messages
     * @param int    $start     the byte the clause starts at
     * @param bool   $excluded  whether the filter is excluded
     *
     * @return list<FilterValue>
     */
    public function read(Field $field, string $typedName, int $start, bool $excluded): array
    {
        $max = $field->maxValues($this->limits->values);
        $values = [];
        $count = 0;
        $extra = null;

        do {
            $from = $this->cursor->position;
            $typed = $this->next($excluded);

            if ('' === $typed) {
                continue;
            }

            if (++$count > $max) {
                $extra ??= $from;

                continue;
            }

            $value = $this->value($field, $typed);

            if ($value instanceof FilterValue) {
                $values[] = $value;
            } else {
                $this->refuse($value, $field, $typedName, $from);
            }
        } while (null !== $this->cursor->take(','));

        if (0 === $count) {
            $this->cursor->report(ProblemKind::MissingValue, $start, ['field' => $typedName]);
        }

        if (null !== $extra) {
            $this->cursor->report(ProblemKind::TooManyValues, $extra, ['field' => $typedName, 'limit' => (string) $max]);
        }

        return $values;
    }

    private function next(bool $excluded): string
    {
        while (Quotes::skipUnclosed($this->cursor, $excluded)) {
        }

        return Quotes::read($this->cursor) ?? Plain::composed($this->cursor->take(self::BARE)[0] ?? '');
    }

    private function value(Field $field, string $typed): FilterValue|ProblemKind
    {
        if (mb_strlen($typed, 'UTF-8') > $this->limits->valueCharacters) {
            return ProblemKind::ValueTooLong;
        }

        return match ($field->kind) {
            FieldKind::Text => new TextValue($typed),
            FieldKind::Choice => $this->textOr($field->choiceSpelled($typed), ProblemKind::NotAChoice),
            FieldKind::Path => $this->textOr(Plain::path($typed), ProblemKind::NotAPath),
            FieldKind::Flag => $this->flag($typed),
            FieldKind::Number => Ranges::numbers($typed),
            FieldKind::Date => Ranges::days($typed, $this->now),
        };
    }

    private function refuse(ProblemKind $kind, Field $field, string $typedName, int $from): void
    {
        $choices = $field->choices();
        $named = implode(', ', \array_slice($choices, 0, self::CHOICES_NAMED));

        $this->cursor->report($kind, $from, [
            'field' => $typedName,
            'limit' => (string) $this->limits->valueCharacters,
            'choices' => \count($choices) > self::CHOICES_NAMED ? $named.'…' : $named,
        ]);
    }

    private function textOr(?string $text, ProblemKind $problem): TextValue|ProblemKind
    {
        return null === $text ? $problem : new TextValue($text);
    }

    private function flag(string $typed): FlagValue|ProblemKind
    {
        $folded = Plain::fold($typed);

        return match (true) {
            \in_array($folded, self::ON, true) => new FlagValue(true),
            \in_array($folded, self::OFF, true) => new FlagValue(false),
            default => ProblemKind::NotAFlag,
        };
    }
}
