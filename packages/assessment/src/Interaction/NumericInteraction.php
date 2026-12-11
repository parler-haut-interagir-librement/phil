<?php

declare(strict_types=1);

namespace Phil\Assessment\Interaction;

use Override;
use Phil\Assessment\Exception\InvalidAnswer;
use Phil\Assessment\Exception\InvalidDecimal;
use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Format\Fields;
use Phil\Assessment\Question\Answer;
use Phil\Assessment\Question\PartialCredit;
use Phil\Assessment\Question\QuestionType;
use Phil\Assessment\Score\Credit;
use Phil\Assessment\Score\Decimal;
use Phil\Assessment\Score\Step;

/**
 * A number within a tolerance of the expected one, both exact decimals: 3.14 with a tolerance of 0.01 accepts 3.13 to
 * 3.15, both ends included. The answer is read with a point or a comma, never as a float.
 */
final readonly class NumericInteraction implements Interaction
{
    public function __construct(
        public Decimal $expected,
        public Decimal $tolerance,
    ) {
        if ($tolerance->isNegative()) {
            throw InvalidQuestion::because('The tolerance of a numeric question is zero or more.');
        }
    }

    #[Override]
    public function type(): QuestionType
    {
        return QuestionType::Numeric;
    }

    #[Override]
    public function partialCredit(): PartialCredit
    {
        return PartialCredit::AllOrNothing;
    }

    #[Override]
    public function answer(mixed $input): Answer
    {
        if (!\is_string($input)) {
            throw InvalidAnswer::because('not_a_number');
        }

        try {
            return new Answer(Decimal::of(strtr(trim($input), ',', '.'))->toString());
        } catch (InvalidDecimal) {
            throw InvalidAnswer::because('not_a_number');
        }
    }

    #[Override]
    public function score(Answer $answer): Credit
    {
        $distance = Decimal::of($answer->text())->minus($this->expected)->abs();
        $parameters = ['tolerance' => $this->tolerance->toString()];

        return $distance->isGreaterThan($this->tolerance)
            ? Credit::none([new Step('numeric.outside', $parameters)])
            : Credit::full([new Step('numeric.within', $parameters)]);
    }

    #[Override]
    public function presentation(string $seed): array
    {
        return [];
    }

    #[Override]
    public function solution(): array
    {
        return ['expected' => $this->expected->toString(), 'tolerance' => $this->tolerance->toString()];
    }

    #[Override]
    public function toArray(): array
    {
        return ['expected' => $this->expected->toString(), 'tolerance' => $this->tolerance->toString()];
    }

    public static function fromFields(Fields $fields): self
    {
        return new self($fields->decimal('expected'), $fields->has('tolerance') ? $fields->decimal('tolerance') : Decimal::zero());
    }
}
