<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Reading;

use DateTimeInterface;
use Phil\SearchQuery\Clause;
use Phil\SearchQuery\Field;
use Phil\SearchQuery\Filter;
use Phil\SearchQuery\Label;
use Phil\SearchQuery\LabelOperator;
use Phil\SearchQuery\ParserLimits;
use Phil\SearchQuery\ProblemKind;
use Phil\SearchQuery\Syntax;
use Phil\SearchQuery\Text;

/**
 * The clauses of one typed text, from the first to the last. A clause that cannot be read is reported and left out: the
 * others are read all the same.
 *
 * @internal
 */
final class ClauseReader
{
    /** Spaces, and closing quotation marks that close nothing. */
    private const string BETWEEN = '['.Plain::SPACE.Quotes::CLOSING.']';

    private const string WORD = '[^'.Plain::SPACE.Quotes::OPENING.Quotes::CLOSING.']+';

    /** @var list<Clause> */
    private array $clauses = [];

    /** @var array<string, true> the options already given */
    private array $options = [];

    private readonly ValueReader $values;

    public function __construct(
        private readonly Cursor $cursor,
        private readonly Syntax $syntax,
        private readonly ParserLimits $limits,
        ?DateTimeInterface $now,
    ) {
        $this->values = new ValueReader($cursor, $limits, $now);
    }

    /**
     * @return list<Clause>
     */
    public function read(): array
    {
        while (true) {
            $this->cursor->take(self::BETWEEN.'+');

            if ($this->cursor->isAtEnd()) {
                return $this->clauses;
            }

            if (\count($this->clauses) >= $this->limits->clauses) {
                $start = $this->cursor->position;
                $this->cursor->moveToEnd();
                $this->cursor->report(ProblemKind::TooManyClauses, $start, ['limit' => (string) $this->limits->clauses]);

                return $this->clauses;
            }

            $this->readClause();
        }
    }

    private function readClause(): void
    {
        $start = $this->cursor->position;
        // A hyphen, or the minus sign some keyboards give, right before what it excludes.
        $excluded = null !== $this->cursor->take('[-\x{2212}](?!'.self::BETWEEN.'|$)');

        while ($this->skipUnclosedBracket() || Quotes::skipUnclosed($this->cursor)) {
            if ($excluded) {
                // `-« solo` still excludes the word: asking for it would be the opposite of what was typed.
                $this->cursor->take(self::BETWEEN.'+');
            }
        }

        if ($this->readLabel($start, $excluded) || $this->readPhrase($start, $excluded) || $this->readFilter($start, $excluded)) {
            return;
        }

        $this->readWord($start, $excluded);

        // The phrase of `-unknown:"solo game"` is excluded with the word it touches.
        if ($excluded && \count($this->clauses) < $this->limits->clauses) {
            $this->readPhrase($this->cursor->position, true);
        }
    }

    private function skipUnclosedBracket(): bool
    {
        $start = $this->cursor->position;

        if (!$this->syntax->labels || null === $this->cursor->take('\[(?![^\[\]]*+\])')) {
            return false;
        }

        $this->cursor->report(ProblemKind::UnclosedBracket, $start);

        return true;
    }

    private function readLabel(int $start, bool $excluded): bool
    {
        $typed = $this->syntax->labels ? $this->cursor->take('\[([^\[\]]*+)\]') : null;

        if (null === $typed) {
            return false;
        }

        preg_match('/^([^=<>!~]*+)(?:(!=|>=|<=|=|<|>|~)(.*))?$/Dsu', $typed[1], $parts);
        $name = self::textOrNull($parts[1] ?? '');
        $operator = LabelOperator::tryFrom($parts[2] ?? '');
        $value = self::textOrNull($parts[3] ?? '');

        if (max(mb_strlen($name ?? '', 'UTF-8'), mb_strlen($value ?? '', 'UTF-8')) > $this->limits->valueCharacters) {
            $this->reportTooLong($start);
        } elseif (null !== Label::fault($name, $operator, $value)) {
            $this->cursor->report(ProblemKind::InvalidLabel, $start);
        } else {
            $this->clauses[] = new Label($name, $operator, $value, $excluded, $this->cursor->spanFrom($start));
        }

        return true;
    }

    private function readPhrase(int $start, bool $excluded): bool
    {
        $phrase = Quotes::read($this->cursor);

        if (null === $phrase) {
            return false;
        }

        if (mb_strlen($phrase, 'UTF-8') > $this->limits->valueCharacters) {
            $this->reportTooLong($start);
        } elseif ('' !== $phrase) {
            $this->clauses[] = Text::phrase($phrase, $excluded, $this->cursor->spanFrom($start));
        }

        return true;
    }

    private function readFilter(int $start, bool $excluded): bool
    {
        $typed = $this->cursor->peek('(\p{L}[\p{L}\p{M}\p{N}_-]{0,63}+):(?<followed>[^\/'.Plain::SPACE.'])?');

        if (null === $typed) {
            return false;
        }

        $name = $typed[1];
        $field = $this->syntax->field($name);

        if (!$field instanceof Field) {
            $this->suggest($name, isset($typed['followed']));

            return false;
        }

        $this->cursor->take('[^:]++:');
        $values = $this->values->read($field, $name, $start);

        if ([] !== $values && $this->allows($field, $name, $start, $excluded)) {
            $this->clauses[] = new Filter($field, $values, $excluded, $this->cursor->spanFrom($start));
        }

        return true;
    }

    /**
     * Whether an option is given once and not excluded; any other field may be both.
     */
    private function allows(Field $field, string $name, int $start, bool $excluded): bool
    {
        if (!$field->single) {
            return true;
        }

        $problem = match (true) {
            $excluded => ProblemKind::ExcludedOption,
            isset($this->options[$field->name]) => ProblemKind::RepeatedOption,
            default => null,
        };

        if (null !== $problem) {
            $this->cursor->report($problem, $start, ['field' => $name]);

            return false;
        }

        $this->options[$field->name] = true;

        return true;
    }

    /**
     * Reports a name close to a declared one, on the name alone: the text is still read as a word.
     */
    private function suggest(string $name, bool $hasValue): void
    {
        $suggestion = $hasValue ? $this->syntax->nearest($name) : null;

        if (null !== $suggestion) {
            $this->cursor->remark(ProblemKind::MisspelledField, $name, ['suggestion' => $suggestion]);
        }
    }

    private function readWord(int $start, bool $excluded): void
    {
        // Nothing is left when an ignored quotation mark or bracket ended the word.
        $word = preg_replace('/[,;!?…]+$/Du', '', $this->cursor->take(self::WORD)[0] ?? '') ?? '';

        // A dash or a full stop on its own is nothing to find.
        if ('' === $word || 1 === preg_match('/^\p{P}+$/Du', $word)) {
            return;
        }

        if (mb_strlen($word, 'UTF-8') > $this->limits->valueCharacters) {
            $this->reportTooLong($start);
        } else {
            $this->clauses[] = Text::word($word, $excluded, $this->cursor->spanFrom($start));
        }
    }

    private function reportTooLong(int $start): void
    {
        $this->cursor->report(ProblemKind::ValueTooLong, $start, ['limit' => (string) $this->limits->valueCharacters]);
    }

    private static function textOrNull(string $typed): ?string
    {
        $text = Plain::clean($typed);

        return '' === $text ? null : $text;
    }
}
