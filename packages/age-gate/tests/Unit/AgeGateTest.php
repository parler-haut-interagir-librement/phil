<?php

declare(strict_types=1);

namespace Phil\AgeGate\Tests\Unit;

use DateTimeImmutable;
use Phil\AgeGate\AgeBracket;
use Phil\AgeGate\AgeBrackets;
use Phil\AgeGate\AgeDecision;
use Phil\AgeGate\AgeGate;
use Phil\AgeGate\AgeSignal;
use Phil\AgeGate\AssuranceMethod;
use Phil\AgeGate\Exception\InvalidAgeBracket;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AgeGate::class)]
#[CoversClass(AgeDecision::class)]
#[CoversClass(InvalidAgeBracket::class)]
#[UsesClass(AgeBracket::class)]
#[UsesClass(AgeBrackets::class)]
#[UsesClass(AgeSignal::class)]
final class AgeGateTest extends TestCase
{
    /**
     * @return iterable<string, array{int, string, AgeDecision}>
     */
    public static function decisions(): iterable
    {
        yield 'an adult at an adult table' => [18, '18+', AgeDecision::Allowed];
        yield 'a teen at an adult table' => [18, '14-17', AgeDecision::Refused];
        yield 'a child at an adult table' => [18, '0-13', AgeDecision::Refused];
        yield 'a teen at a teen table' => [14, '14-17', AgeDecision::Allowed];
        yield 'an adult at a teen table' => [14, '18+', AgeDecision::Allowed];
        yield 'a child at a teen table' => [14, '0-13', AgeDecision::Refused];
        yield 'a child where everyone is welcome' => [0, '0-13', AgeDecision::Allowed];
    }

    #[DataProvider('decisions')]
    public function testTheGateDecidesByTheBracketDeclared(int $minimumAge, string $answer, AgeDecision $decision): void
    {
        $brackets = AgeBrackets::quebec();
        $gate = new AgeGate($minimumAge, $brackets);
        $signal = new AgeSignal($brackets->choose($answer), AssuranceMethod::SelfDeclaration, new DateTimeImmutable());

        self::assertSame($minimumAge, $gate->minimumAge);
        self::assertSame($decision, $gate->decide($signal));
        self::assertSame(AgeDecision::Allowed === $decision, $gate->decide($signal)->allows());
    }

    public function testWithoutASignalTheBracketsAreAsked(): void
    {
        self::assertSame(AgeDecision::SignalNeeded, new AgeGate(18, AgeBrackets::quebec())->decide(null));
        self::assertFalse(AgeDecision::SignalNeeded->allows());
    }

    public function testAGateAtZeroOpensWithoutASignal(): void
    {
        self::assertSame(AgeDecision::Allowed, new AgeGate(0, AgeBrackets::quebec())->decide(null));
    }

    public function testABracketFromElsewhereThatStraddlesTheMinimumLeavesItUndetermined(): void
    {
        $platform = new AgeSignal(AgeBracket::between(13, 15), AssuranceMethod::Estimation, new DateTimeImmutable());

        self::assertSame(AgeDecision::Undetermined, new AgeGate(14, AgeBrackets::quebec())->decide($platform));
        self::assertFalse(AgeDecision::Undetermined->allows());
        self::assertFalse(AgeDecision::Refused->allows());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function minimumAgesNotSeparated(): iterable
    {
        yield 'between two thresholds' => [16];
        yield 'negative' => [-1];
        yield 'beyond every threshold' => [200];
    }

    #[DataProvider('minimumAgesNotSeparated')]
    public function testAMinimumAgeThatIsNotAThresholdIsRefused(int $minimumAge): void
    {
        $this->expectException(InvalidAgeBracket::class);
        $this->expectExceptionMessageIs(\sprintf('A gate at %1$d years needs %1$d among the thresholds of the brackets, or no answer would decide it.', $minimumAge));

        new AgeGate($minimumAge, AgeBrackets::quebec());
    }
}
