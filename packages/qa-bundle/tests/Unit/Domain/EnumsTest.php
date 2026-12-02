<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Unit\Domain;

use BackedEnum;
use Phil\QaBundle\Domain\Enum\AnswerSort;
use Phil\QaBundle\Domain\Enum\CloseReason;
use Phil\QaBundle\Domain\Enum\PostKind;
use Phil\QaBundle\Domain\Enum\QaAction;
use Phil\QaBundle\Domain\Enum\QuestionSort;
use Phil\QaBundle\Domain\Enum\RecognitionReason;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use UnitEnum;

/**
 * The values stored in the tables, dispatched in the events or named in the configuration: the CHANGELOG reports a
 * change of any of them.
 */
#[CoversNothing]
final class EnumsTest extends TestCase
{
    /**
     * @param class-string<UnitEnum&BackedEnum> $enum
     *
     * @return list<int|string>
     */
    private function values(string $enum): array
    {
        return array_map(static fn (BackedEnum $case): int|string => $case->value, $enum::cases());
    }

    public function testTheValues(): void
    {
        self::assertSame(['duplicate', 'off_topic', 'needs_details', 'opinion_based'], $this->values(CloseReason::class));
        self::assertSame(['newest', 'active', 'unanswered', 'top', 'hot'], $this->values(QuestionSort::class));
        self::assertSame(['votes', 'newest', 'oldest'], $this->values(AnswerSort::class));
        self::assertSame(['ask', 'answer', 'vote'], $this->values(QaAction::class));
        self::assertSame(['question_upvoted', 'answer_upvoted', 'answer_accepted'], $this->values(RecognitionReason::class));
        self::assertSame(['question', 'answer'], $this->values(PostKind::class));
    }
}
