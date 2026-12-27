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
    private const string WORD = '[^'.Plain::SPACE.Quotes::OPENING.Quotes::CLOSING.']+';

    /** Four times the letters of the longest name: a letter and its accents are up to four code points. */
    private const string NAME = '\p{L}[\p{L}\p{M}\p{N}_-]{0,255}+';

    /** @var list<Clause> */
    private array $clauses = [];

    /** @var list<string> the options already given */
    private array $options = [];

    private int $namesCompared = 0;

    /** Whether the last clause is excluded and what follows touches it. */
    private bool $excludesNext = false;

    /** Whether the last clause is of the list an excluded filter starts, and a comma ends or follows it: `-tag:a, b`. */
    private bool $listGoesOn = false;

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
            $this->cursor->take(Quotes::BETWEEN.'+');

            if ($this->cursor->isAtEnd()) {
                return $this->clauses;
            }

            if (\count($this->clauses) < $this->limits->clauses) {
                $this->readClause();
            } else {
                $this->leaveOutTheRest();
            }
        }
    }

    private function leaveOutTheRest(): void
    {
        // A question mark typed at the end is nothing to look for.
        if (null !== $this->cursor->take('['.Plain::SPACE.'\p{P}]*+$')) {
            return;
        }

        $start = $this->cursor->position;
        $this->cursor->moveToEnd();
        $this->cursor->report(ProblemKind::TooManyClauses, $start, ['limit' => (string) $this->limits->clauses]);
    }

    private function readClause(): void
    {
        $start = $this->cursor->position;
        // A hyphen, or the minus sign some keyboards give, right before what it excludes.
        $excluded = null !== $this->cursor->take('[-\x{2212}](?!'.Quotes::BETWEEN.'|$)') || $this->excludesNext || ($this->listGoesOn && !$this->isAtFilterOrLabel());

        while ($this->skipUnclosedBracket($excluded) || Quotes::skipUnclosed($this->cursor, $excluded)) {
        }

        $filtered = false;

        if (!$this->readLabel($start, $excluded) && !$this->readPhrase($start, $excluded)) {
            $filtered = $this->readFilter($start, $excluded);

            if (!$filtered) {
                $this->readWord($start, $excluded);
            }
        }

        $this->listGoesOn = $excluded && ($filtered || $this->listGoesOn) && null !== $this->cursor->peek('(?<=,)|,');

        // `-unknown:"solo game"` and `-"solo"game` exclude both parts: asking for the second would be the opposite of what
        // was typed.
        $this->cursor->take('['.Quotes::CLOSING.']+');
        $this->excludesNext = $excluded && null !== $this->cursor->peek('[^'.Plain::SPACE.']');
    }

    private function isAtFilterOrLabel(): bool
    {
        $name = $this->cursor->peek('('.self::NAME.'):')[1] ?? null;

        return (null !== $name && $this->syntax->field($name) instanceof Field) || ($this->syntax->labels && null !== $this->cursor->peek('\['));
    }

    private function skipUnclosedBracket(bool $excluded): bool
    {
        $start = $this->cursor->position;

        if (!$this->syntax->labels || null === $this->cursor->take('\[(?![^\[\]]*+\])')) {
            return false;
        }

        $this->cursor->report(ProblemKind::UnclosedBracket, $start);

        if ($excluded) {
            $this->cursor->take(Quotes::BETWEEN.'+');
        }

        return true;
    }

    private function readLabel(int $start, bool $excluded): bool
    {
        $typed = $this->syntax->labels ? $this->cursor->take('\[([^\[\]]*+)\]') : null;

        if (null === $typed) {
            return false;
        }

        $named = strcspn($typed[1], '=<>!~');
        $compared = substr($typed[1], $named);
        $operator = LabelOperator::tryFrom(substr($compared, 0, 2)) ?? LabelOperator::tryFrom(substr($compared, 0, 1));
        $name = $this->textOrNull(substr($typed[1], 0, $named));
        $value = $this->textOrNull(substr($compared, \strlen($operator->value ?? '')));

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
        $typed = $this->cursor->peek('('.self::NAME.'):(?<followed>[^\/'.Plain::SPACE.'])?');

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
            \in_array($field->name, $this->options, true) => ProblemKind::RepeatedOption,
            default => null,
        };

        if (null !== $problem) {
            $this->cursor->report($problem, $start, ['field' => $name]);

            return false;
        }

        $this->options[] = $field->name;

        return true;
    }

    /**
     * Reports a name close to a declared one, on the name alone: the text is still read as a word.
     */
    private function suggest(string $name, bool $hasValue): void
    {
        $suggestion = $hasValue && ++$this->namesCompared <= ParserLimits::SUGGESTIONS ? $this->syntax->nearest($name) : null;

        if (null !== $suggestion) {
            $this->cursor->remark(ProblemKind::MisspelledField, $name, ['suggestion' => $suggestion]);
        }
    }

    private function readWord(int $start, bool $excluded): void
    {
        // Nothing is left when an ignored quotation mark or bracket ended the word.
        $word = mb_rtrim(Plain::composed($this->cursor->take(self::WORD)[0] ?? ''), ',;!?…', 'UTF-8');

        // A dash or a full stop on its own is nothing to find.
        if ('' === $word || null !== Pattern::match('/^\p{P}+$/Du', $word)) {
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

    private function textOrNull(string $typed): ?string
    {
        $text = Plain::composed(Plain::clean($typed));

        return '' === $text ? null : $text;
    }
}
