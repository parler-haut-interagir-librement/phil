<?php

declare(strict_types=1);

namespace Phil\Assessment\Question;

/**
 * The kinds of question, with the partial credit each declares: the first is its default. The vocabulary follows the
 * interactions of QTI 3.0, used as a checklist; the format of the library is its own.
 */
enum QuestionType: string
{
    /** One choice among several. */
    case SingleChoice = 'single_choice';
    /** Several choices among several. */
    case MultipleChoice = 'multiple_choice';
    /** A statement that is true or false. */
    case TrueFalse = 'true_false';
    /** A few words compared to accepted patterns. */
    case ShortAnswer = 'short_answer';
    /** A number within a tolerance of the expected one. */
    case Numeric = 'numeric';
    /** Each premise matched to a target. */
    case Matching = 'matching';
    /** Items put back in order. */
    case Ordering = 'ordering';
    /** A text with gaps to fill. */
    case Cloze = 'cloze';
    /** A free text a person marks by hand. */
    case Essay = 'essay';

    /**
     * The partial credit this type may declare, its default first.
     *
     * @return non-empty-list<PartialCredit>
     */
    public function partialCredits(): array
    {
        return match ($this) {
            self::SingleChoice, self::TrueFalse, self::Numeric => [PartialCredit::AllOrNothing],
            self::MultipleChoice => [PartialCredit::AllOrNothing, PartialCredit::RightMinusWrong],
            self::ShortAnswer, self::Matching, self::Cloze => [PartialCredit::AllOrNothing, PartialCredit::PerPart],
            self::Ordering => [PartialCredit::AllOrNothing, PartialCredit::PerPart, PartialCredit::Transitions],
            self::Essay => [PartialCredit::PerPart],
        };
    }

    public function isMarkedByHand(): bool
    {
        return self::Essay === $this;
    }
}
