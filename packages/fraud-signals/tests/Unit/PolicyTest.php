<?php

declare(strict_types=1);

namespace Phil\FraudSignals\Tests\Unit;

use Phil\FraudSignals\Decision;
use Phil\FraudSignals\Exception\InvalidConfiguration;
use Phil\FraudSignals\Policy;
use Phil\FraudSignals\Weight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Policy::class)]
#[CoversClass(Weight::class)]
final class PolicyTest extends TestCase
{
    public function testTheDefaults(): void
    {
        $policy = Policy::of();

        self::assertSame(30, $policy->review);
        self::assertSame(70, $policy->hold);
        self::assertFalse($policy->observe);
        self::assertSame([], $policy->observing);
        self::assertFalse($policy->observes('card.attempts'));
    }

    public function testAScoreBecomesADecision(): void
    {
        $policy = Policy::of(review: 20, hold: 60);

        self::assertSame(Decision::Accept, $policy->decisionFor(0));
        self::assertSame(Decision::Accept, $policy->decisionFor(19));
        self::assertSame(Decision::Review, $policy->decisionFor(20));
        self::assertSame(Decision::Review, $policy->decisionFor(59));
        self::assertSame(Decision::Hold, $policy->decisionFor(60));
        self::assertSame(Decision::Hold, $policy->decisionFor(100));
    }

    public function testReviewAndHoldMayBeOne(): void
    {
        $policy = Policy::of(review: 50, hold: 50);

        self::assertSame(Decision::Accept, $policy->decisionFor(49));
        self::assertSame(Decision::Hold, $policy->decisionFor(50));
    }

    public function testWhatIsObserved(): void
    {
        $policy = Policy::of(observing: ['ip.tor', 'ip.tor', 'email.disposable']);

        self::assertSame(['ip.tor', 'email.disposable'], $policy->observing);
        self::assertTrue($policy->observes('ip.tor'));
        self::assertTrue($policy->observes('email.disposable'));
        self::assertFalse($policy->observes('card.attempts'));
        self::assertTrue(Policy::of(observe: true)->observes('card.attempts'));
    }

    public function testTheBoundsOfTheScores(): void
    {
        Policy::of(review: 1, hold: 1);
        Policy::of(review: 100, hold: 100);

        foreach ([[0, 70, 'The review score is 1 to 100.'], [101, 101, 'The review score is 1 to 100.'], [40, 39, 'The hold score is 40 to 100.'], [40, 101, 'The hold score is 40 to 100.']] as [$review, $hold, $message]) {
            try {
                Policy::of(review: $review, hold: $hold);
                self::fail('The policy was built.');
            } catch (InvalidConfiguration $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
    }
}
