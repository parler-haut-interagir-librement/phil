<?php

declare(strict_types=1);

namespace Phil\Assessment\Interaction;

use Override;
use Phil\Assessment\Exception\InvalidAnswer;
use Phil\Assessment\Format\Fields;
use Phil\Assessment\Question\Answer;
use Phil\Assessment\Question\PartialCredit;
use Phil\Assessment\Question\QuestionType;
use Phil\Assessment\Score\Credit;
use Phil\Assessment\Score\Step;

/**
 * A statement that is true or false, answered `true` or `false`.
 */
final readonly class TrueFalseInteraction implements Interaction
{
    public function __construct(
        public bool $correct,
    ) {
    }

    #[Override]
    public function type(): QuestionType
    {
        return QuestionType::TrueFalse;
    }

    #[Override]
    public function partialCredit(): PartialCredit
    {
        return PartialCredit::AllOrNothing;
    }

    #[Override]
    public function answer(mixed $input): Answer
    {
        return match ($input) {
            'true', true => new Answer('true'),
            'false', false => new Answer('false'),
            default => throw InvalidAnswer::because('not_true_or_false'),
        };
    }

    #[Override]
    public function score(Answer $answer): Credit
    {
        return ($this->correct ? 'true' : 'false') === $answer->text()
            ? Credit::full([new Step('true_false.right')])
            : Credit::none([new Step('true_false.wrong')]);
    }

    #[Override]
    public function presentation(string $seed): array
    {
        return [];
    }

    #[Override]
    public function solution(): array
    {
        return ['correct' => $this->correct];
    }

    #[Override]
    public function toArray(): array
    {
        return ['correct' => $this->correct];
    }

    public static function fromFields(Fields $fields): self
    {
        return new self($fields->requiredBool('correct'));
    }
}
