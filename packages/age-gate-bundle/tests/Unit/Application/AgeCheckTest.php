<?php

declare(strict_types=1);

namespace Phil\AgeGateBundle\Tests\Unit\Application;

use Phil\AgeGate\AgeBrackets;
use Phil\AgeGate\AgeDecision;
use Phil\AgeGate\AssuranceMethod;
use Phil\AgeGate\Exception\InvalidAgeBracket;
use Phil\AgeGate\Exception\InvalidAgeSignal;
use Phil\AgeGateBundle\Application\AgeCheck;
use Phil\AgeGateBundle\Tests\Unit\Fixture\Site;
use Phil\AgeGateBundle\Tests\Unit\Fixture\Table;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AgeCheck::class)]
final class AgeCheckTest extends TestCase
{
    public function testWithoutASignalOnlyContentForEveryoneOpens(): void
    {
        $check = new Site()->check;

        self::assertFalse($check->hasSignal());
        self::assertSame(AgeDecision::Allowed, $check->decide(0));
        self::assertSame(AgeDecision::Allowed, $check->decide(new Table(0)));
        self::assertSame(AgeDecision::SignalNeeded, $check->decide(18));
        self::assertSame(AgeDecision::SignalNeeded, $check->decide(new Table(14)));
    }

    public function testTheBracketDeclaredDecidesEachMinimumAge(): void
    {
        $site = new Site();
        $signal = $site->check->declare('14-17');

        self::assertSame('14-17', $signal->bracket->key());
        self::assertSame(AssuranceMethod::SelfDeclaration, $signal->method);
        self::assertSame('2026-12-11T19:30:00+00:00', $signal->observedAt->format(\DATE_ATOM));
        self::assertTrue($site->check->hasSignal());
        self::assertSame(AgeDecision::Allowed, $site->check->decide(new Table(14)));
        self::assertSame(AgeDecision::Refused, $site->check->decide(18));
    }

    public function testTheFirstAnswerStandsForTheVisit(): void
    {
        $site = new Site();
        $site->check->declare('0-13');

        self::assertSame('0-13', $site->check->declare('18+')->bracket->key());
        self::assertSame(AgeDecision::Refused, $site->check->decide(18));
    }

    public function testTheSitesBrackets(): void
    {
        $brackets = new AgeBrackets(13, 14, 16, 18);

        self::assertSame($brackets, new Site(brackets: $brackets)->check->brackets());
    }

    public function testAMinimumAgeThatIsNoThresholdIsAMistakeOfTheApplication(): void
    {
        $this->expectException(InvalidAgeBracket::class);
        $this->expectExceptionMessageIs('A gate at 16 years needs 16 among the thresholds of the brackets, or no answer would decide it.');

        new Site()->check->decide(new Table(16));
    }

    public function testAnAnswerThatIsNoBracketIsRefused(): void
    {
        $site = new Site();

        try {
            $site->check->declare('16-17');
            self::fail('A bracket the site does not offer was taken.');
        } catch (InvalidAgeSignal $invalidAgeSignal) {
            self::assertSame('The answer is not one of the age brackets offered.', $invalidAgeSignal->getMessage());
        }

        self::assertFalse($site->check->hasSignal());
    }
}
