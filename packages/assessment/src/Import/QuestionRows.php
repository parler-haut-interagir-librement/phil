<?php

declare(strict_types=1);

namespace Phil\Assessment\Import;

use DateTimeImmutable;
use Phil\Assessment\Exception\InvalidDecimal;
use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Exception\InvalidRow;
use Phil\Assessment\Interaction\AnswerPattern;
use Phil\Assessment\Interaction\ChoiceInteraction;
use Phil\Assessment\Interaction\ClozeInteraction;
use Phil\Assessment\Interaction\EssayInteraction;
use Phil\Assessment\Interaction\Gap;
use Phil\Assessment\Interaction\Interaction;
use Phil\Assessment\Interaction\MatchingInteraction;
use Phil\Assessment\Interaction\NumericInteraction;
use Phil\Assessment\Interaction\OrderingInteraction;
use Phil\Assessment\Interaction\ShortAnswerInteraction;
use Phil\Assessment\Interaction\TrueFalseInteraction;
use Phil\Assessment\Interaction\Unit;
use Phil\Assessment\Question\Choice;
use Phil\Assessment\Question\PartialCredit;
use Phil\Assessment\Question\Question;
use Phil\Assessment\Question\QuestionType;
use Phil\Assessment\Score\Decimal;

/**
 * A row of the CSV file of questions read as a question, cell by cell, the cell at fault named when it breaks a rule.
 * Lists are separated by `|`; the alternatives of a gap by `;`. The choices of a question, the premises and targets of
 * a matching one written `premise = target`, and the items of an ordering one in the right order get the identifiers
 * `1`, `2`, `3`… in their order, which the `correct` cell of a choice question names.
 */
final class QuestionRows
{
    private function __construct()
    {
    }

    /**
     * @param array<string, string|int|bool|DateTimeImmutable|null> $values the row's values by column, null for an empty cell
     *
     * @throws InvalidRow when a cell breaks a rule of the question
     */
    public static function question(array $values): Question
    {
        $type = QuestionType::tryFrom(self::text($values, 'type')) ?? throw new InvalidRow('type', 'This is not a type of question.');
        $partial = self::text($values, 'partial_credit');
        $partialCredit = '' === $partial ? $type->partialCredits()[0] : (PartialCredit::tryFrom($partial) ?? throw new InvalidRow('partial_credit', 'This is not a partial credit.'));

        try {
            $interaction = self::interaction($type, $partialCredit, $values);
        } catch (InvalidQuestion $invalidQuestion) {
            throw new InvalidRow('correct', $invalidQuestion->getMessage());
        }

        $stimulus = self::text($values, 'stimulus');
        $tags = self::list(self::text($values, 'tags'));

        try {
            return new Question(self::text($values, 'question_id'), 1, self::text($values, 'stem'), $interaction, self::text($values, 'feedback'), '' === $stimulus ? null : $stimulus, $tags);
        } catch (InvalidQuestion $invalidQuestion) {
            throw new InvalidRow(null, $invalidQuestion->getMessage());
        }
    }

    /**
     * @param array<string, string|int|bool|DateTimeImmutable|null> $values
     */
    private static function interaction(QuestionType $type, PartialCredit $partialCredit, array $values): Interaction
    {
        $choices = self::list(self::text($values, 'choices'));
        $correct = self::text($values, 'correct');
        $caseSensitive = true === ($values['case_sensitive'] ?? null);

        return match ($type) {
            QuestionType::SingleChoice, QuestionType::MultipleChoice => new ChoiceInteraction(self::numbered($choices, 50), self::list($correct), QuestionType::MultipleChoice === $type, $partialCredit, self::draw($type, $values)),
            QuestionType::TrueFalse => new TrueFalseInteraction(self::truth($correct)),
            QuestionType::ShortAnswer => new ShortAnswerInteraction(self::patterns($correct), $caseSensitive, 200, $partialCredit),
            QuestionType::Numeric => new NumericInteraction(self::decimal($correct, 'correct'), self::decimal(self::text($values, 'tolerance', '0'), 'tolerance'), ...self::unit($values)),
            QuestionType::Matching => self::matching($choices, $partialCredit),
            QuestionType::Ordering => new OrderingInteraction(self::numbered($choices, 30), $partialCredit),
            QuestionType::Cloze => self::cloze(self::text($values, 'stem'), $correct, $caseSensitive, $partialCredit),
            QuestionType::Essay => new EssayInteraction(10_000, $correct),
        };
    }

    /**
     * @param list<string> $texts
     *
     * @return list<Choice>
     */
    private static function numbered(array $texts, int $max): array
    {
        try {
            $choices = array_map(static fn (string $text, int $index): Choice => new Choice((string) ($index + 1), $text), $texts, array_keys($texts));
            Choice::ids($choices, 'choices', 2, $max);

            return $choices;
        } catch (InvalidQuestion $invalidQuestion) {
            throw new InvalidRow('choices', $invalidQuestion->getMessage());
        }
    }

    /**
     * @param list<string> $pairs
     */
    private static function matching(array $pairs, PartialCredit $partialCredit): MatchingInteraction
    {
        $premises = [];
        $targets = [];
        $links = [];

        foreach ($pairs as $index => $pair) {
            [$premise, $target] = array_map(trim(...), explode('=', $pair, 2)) + ['', ''];

            if ('' === $premise || '' === $target) {
                throw new InvalidRow('choices', 'Each pair of a matching question is written "premise = target".');
            }

            $targets[$target] ??= (string) (\count($targets) + 1);
            $premises[] = $premise;
            $links[$index + 1] = $targets[$target];
        }

        try {
            return new MatchingInteraction(
                self::numbered($premises, 30),
                array_map(static fn (string $text, string $id): Choice => new Choice($id, $text), array_keys($targets), $targets),
                $links,
                $partialCredit,
            );
        } catch (InvalidQuestion $invalidQuestion) {
            throw new InvalidRow('choices', $invalidQuestion->getMessage());
        }
    }

    private static function cloze(string $stem, string $correct, bool $caseSensitive, PartialCredit $partialCredit): ClozeInteraction
    {
        $gaps = [];

        foreach (self::list($correct) as $index => $alternatives) {
            $gaps[$index + 1] = new Gap(array_values(array_filter(array_map(trim(...), explode(';', $alternatives)), static fn (string $text): bool => '' !== $text)), $caseSensitive);
        }

        return new ClozeInteraction($stem, $gaps, $partialCredit);
    }

    /**
     * @return list<AnswerPattern>
     */
    private static function patterns(string $cell): array
    {
        $patterns = [];

        foreach (self::list($cell) as $pattern) {
            // "Paris" is worth all the points; "Pari*=50" half of them.
            if (1 === preg_match('/(.*)=(\d{1,3})$/s', $pattern, $parts)) {
                $patterns[] = new AnswerPattern(trim($parts[1]), (int) $parts[2]);
            } else {
                $patterns[] = new AnswerPattern($pattern);
            }
        }

        return $patterns;
    }

    /**
     * @param array<string, string|int|bool|DateTimeImmutable|null> $values
     */
    private static function draw(QuestionType $type, array $values): ?int
    {
        $draw = $values['draw'] ?? null;

        if (\is_int($draw) && (QuestionType::SingleChoice !== $type || $draw < 2)) {
            throw new InvalidRow('draw', 'Only a single choice draws its choices, two at least.');
        }

        return \is_int($draw) ? $draw : null;
    }

    /**
     * The unit of a numeric question and whether it admits equivalent units.
     *
     * @param array<string, string|int|bool|DateTimeImmutable|null> $values
     *
     * @return array{?Unit, bool}
     */
    private static function unit(array $values): array
    {
        $symbol = self::text($values, 'unit');
        $equivalent = true === ($values['equivalent_units'] ?? null);

        if ('' === $symbol) {
            return $equivalent ? throw new InvalidRow('equivalent_units', 'Only a numeric question with a unit admits equivalent units.') : [null, false];
        }

        return [Unit::tryFrom($symbol) ?? throw new InvalidRow('unit', \sprintf('A numeric question takes one of the units %s.', implode(', ', Unit::symbols()))), $equivalent];
    }

    private static function truth(string $cell): bool
    {
        return match (strtolower($cell)) {
            'true', 'vrai' => true,
            'false', 'faux' => false,
            default => throw new InvalidRow('correct', 'A true or false question is answered "true" or "false".'),
        };
    }

    private static function decimal(string $cell, string $column): Decimal
    {
        try {
            return Decimal::of(strtr($cell, ',', '.'));
        } catch (InvalidDecimal) {
            throw new InvalidRow($column, 'This is not a decimal of at most 9 digits before the point and 6 after it.');
        }
    }

    /**
     * @return list<string>
     */
    private static function list(string $cell): array
    {
        return array_values(array_filter(array_map(trim(...), explode('|', $cell)), static fn (string $part): bool => '' !== $part));
    }

    /**
     * @param array<string, string|int|bool|DateTimeImmutable|null> $values
     */
    private static function text(array $values, string $column, string $default = ''): string
    {
        $value = $values[$column] ?? null;

        return \is_string($value) ? trim($value) : $default;
    }
}
