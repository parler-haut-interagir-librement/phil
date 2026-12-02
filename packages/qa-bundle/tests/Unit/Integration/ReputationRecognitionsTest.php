<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Unit\Integration;

use Phil\QaBundle\Domain\Enum\RecognitionReason;
use Phil\QaBundle\Integration\Reputation\ReputationRecognitions;
use Phil\Reputation\InMemoryReputationStore;
use Phil\Reputation\Reputation;
use Phil\Reputation\ReputationRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(ReputationRecognitions::class)]
final class ReputationRecognitionsTest extends TestCase
{
    private function reputation(): Reputation
    {
        return new Reputation(ReputationRules::default(), new InMemoryReputationStore(), new MockClock('2026-12-02 10:00 UTC'));
    }

    public function testVotesAndAcceptancesBecomeReputation(): void
    {
        $reputation = $this->reputation();
        $recognitions = new ReputationRecognitions($reputation);
        $start = $reputation->pointsOf('bob');

        $recognitions->grant(RecognitionReason::AnswerUpvoted, 'cy', 'bob', 'qa:answer:1');
        self::assertSame($start + 10, $reputation->pointsOf('bob'));
        $recognitions->grant(RecognitionReason::AnswerAccepted, 'ana', 'bob', 'qa:answer:1');
        self::assertSame($start + 25, $reputation->pointsOf('bob'));
        $recognitions->grant(RecognitionReason::QuestionUpvoted, 'cy', 'bob', 'qa:question:2');
        self::assertSame($start + 35, $reputation->pointsOf('bob'));

        $recognitions->withdraw(RecognitionReason::AnswerAccepted, 'ana', 'bob', 'qa:answer:1');
        self::assertSame($start + 20, $reputation->pointsOf('bob'));
        $recognitions->withdraw(RecognitionReason::AnswerUpvoted, 'cy', 'bob', 'qa:answer:1');
        $recognitions->withdraw(RecognitionReason::QuestionUpvoted, 'cy', 'bob', 'qa:question:2');
        self::assertSame($start, $reputation->pointsOf('bob'));
    }

    public function testAReasonLeftOutGivesNothing(): void
    {
        $reputation = $this->reputation();
        $recognitions = new ReputationRecognitions($reputation, ['answer_accepted' => 'accepted']);
        $start = $reputation->pointsOf('bob');

        $recognitions->grant(RecognitionReason::AnswerUpvoted, 'cy', 'bob', 'qa:answer:1');
        self::assertSame($start, $reputation->pointsOf('bob'));
        $recognitions->grant(RecognitionReason::AnswerAccepted, 'ana', 'bob', 'qa:answer:1');
        self::assertSame($start + 15, $reputation->pointsOf('bob'));
        $recognitions->withdraw(RecognitionReason::AnswerUpvoted, 'cy', 'bob', 'qa:answer:1');
        self::assertSame($start + 15, $reputation->pointsOf('bob'));
    }
}
