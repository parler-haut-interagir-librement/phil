<?php

declare(strict_types=1);

namespace Phil\Assessment\Definition;

use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Question\Identifier;
use Phil\Assessment\Score\Decimal;

/**
 * An assessment: its 1 to 500 questions with their points, its behaviour, its time limit, the attempts a person may
 * make and the mark that passes it. The time limit is in seconds, from a minute to a day; none is no limit.
 */
final readonly class Assessment
{
    public const int MAX_ITEMS = 500;

    public const int MAX_TITLE = 200;

    /**
     * @param list<AssessmentItem> $items
     */
    public function __construct(
        public string $id,
        public string $title,
        public array $items,
        public Behaviour $behaviour,
        public ?int $timeLimit = null,
        public ?int $maxAttempts = null,
        public ?Decimal $passMark = null,
    ) {
        Identifier::assert($id, 'assessment');
        Identifier::text($title, 'title of an assessment', self::MAX_TITLE);

        if ([] === $items || \count($items) > self::MAX_ITEMS) {
            throw InvalidQuestion::because(\sprintf('An assessment has 1 to %d questions.', self::MAX_ITEMS));
        }

        $questions = array_map(static fn (AssessmentItem $item): string => $item->question, $items);

        if (\count(array_unique($questions)) !== \count($questions)) {
            throw InvalidQuestion::because('An assessment holds a question once.');
        }

        if (null !== $timeLimit && ($timeLimit < 60 || $timeLimit > 86_400)) {
            throw InvalidQuestion::because('The time limit of an assessment is 60 to 86,400 seconds.');
        }

        if (null !== $maxAttempts && ($maxAttempts < 1 || $maxAttempts > 100)) {
            throw InvalidQuestion::because('An assessment allows 1 to 100 attempts per person.');
        }

        if ($passMark instanceof Decimal && ($passMark->isNegative() || $passMark->isGreaterThan($this->maximum()))) {
            throw InvalidQuestion::because('The pass mark of an assessment is from 0 to its highest mark.');
        }
    }

    /**
     * The highest mark: the sum of the points, times 3 with certainty-based marking.
     */
    public function maximum(): Decimal
    {
        $total = Decimal::zero();

        foreach ($this->items as $item) {
            $total = $total->plus($item->points);
        }

        return $total->timesInt($this->behaviour->maximumFactor());
    }
}
