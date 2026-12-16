<?php

declare(strict_types=1);

namespace Phil\FraudSignals\Tests\Unit;

use Phil\FraudSignals\Assessment;
use Phil\FraudSignals\Decision;
use Phil\FraudSignals\Finding;
use Phil\FraudSignals\SubjectKind;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Assessment::class)]
#[CoversClass(Finding::class)]
final class AssessmentTest extends TestCase
{
    public function testTheReasonsOfTheCountedFindingsComeFirst(): void
    {
        $assessment = new Assessment(SubjectKind::Order, Decision::Review, Decision::Hold, 40, 80, [
            new Finding('ip.tor', 'ip.listed', 'The IP address is on the list tor.', ['list' => 'tor'], 40, true),
            new Finding('card.attempts', 'card.attempts', 'Five attempts.', [], 40),
        ]);

        self::assertTrue($assessment->isObserved());
        self::assertSame(['Five attempts.', 'The IP address is on the list tor. (observed)'], $assessment->reasons());
        self::assertSame(['ip.tor', 'card.attempts'], $assessment->signals());
    }

    public function testNothingObservedWhenTheDecisionsAgree(): void
    {
        $assessment = new Assessment(SubjectKind::SignUp, Decision::Accept, Decision::Accept, 0, 0, []);

        self::assertFalse($assessment->isObserved());
        self::assertSame([], $assessment->reasons());
        self::assertSame([], $assessment->signals());
    }

    public function testAFindingObservedKeepsWhatItSays(): void
    {
        $finding = new Finding('a', 'b', 'c', ['d' => 1], 7);
        $observed = $finding->asObserved();

        self::assertFalse($finding->observed);
        self::assertTrue($observed->observed);
        self::assertSame(['a', 'b', 'c', ['d' => 1], 7], [$observed->signal, $observed->reason, $observed->message, $observed->parameters, $observed->weight]);
    }
}
