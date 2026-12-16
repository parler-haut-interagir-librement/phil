<?php

declare(strict_types=1);

namespace Phil\AgeGate\Tests\Unit;

use Phil\AgeGate\AgeBracket;
use Phil\AgeGate\AgeBrackets;
use Phil\AgeGate\Exception\InvalidAgeBracket;
use Phil\AgeGate\Exception\InvalidAgeSignal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AgeBrackets::class)]
#[CoversClass(InvalidAgeBracket::class)]
#[CoversClass(InvalidAgeSignal::class)]
#[UsesClass(AgeBracket::class)]
final class AgeBracketsTest extends TestCase
{
    public function testQuebecCutsAtTheAgeOfConsentAndOfMajority(): void
    {
        $brackets = AgeBrackets::quebec();

        self::assertSame(['0-13', '14-17', '18+'], array_map(static fn (AgeBracket $bracket): string => $bracket->key(), $brackets->brackets));
        self::assertSame([14, 18], $brackets->thresholds);
    }

    public function testTheBracketsRunFromZeroToNoLimit(): void
    {
        $brackets = new AgeBrackets(1, 13, 16, 150);

        self::assertSame(['0-0', '1-12', '13-15', '16-149', '150+'], array_map(static fn (AgeBracket $bracket): string => $bracket->key(), $brackets->brackets));
        self::assertSame([1, 13, 16, 150], $brackets->thresholds);
    }

    public function testNamedThresholdsAreListed(): void
    {
        self::assertSame([13, 18], new AgeBrackets(13, ...['adult' => 18])->thresholds);
    }

    /**
     * @return iterable<string, list<int>>
     */
    public static function badThresholds(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-3];
        yield 'over 150' => [151];
        yield 'a repeated threshold' => [14, 14];
        yield 'decreasing' => [18, 14];
        yield 'over 150 after another' => [14, 151];
    }

    #[DataProvider('badThresholds')]
    public function testThresholdsThatAreNotIncreasingAgesAreRefused(int $threshold, int ...$thresholds): void
    {
        $this->expectException(InvalidAgeBracket::class);
        $this->expectExceptionMessageIs('The thresholds of the brackets are increasing ages from 1 to 150.');

        new AgeBrackets($threshold, ...$thresholds);
    }

    public function testAnAnswerIsOneOfTheBracketsOffered(): void
    {
        $brackets = AgeBrackets::quebec();

        self::assertSame($brackets->brackets[0], $brackets->choose('0-13'));
        self::assertSame($brackets->brackets[1], $brackets->choose('14-17'));
        self::assertSame($brackets->brackets[2], $brackets->choose('18+'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function answersNotOffered(): iterable
    {
        yield 'empty' => [''];
        yield 'a bracket of other thresholds' => ['16+'];
        yield 'an age' => ['18'];
        yield 'a date of birth' => ['2008-01-01'];
    }

    #[DataProvider('answersNotOffered')]
    public function testAnAnswerNotOfferedIsRefused(string $answer): void
    {
        $this->expectException(InvalidAgeSignal::class);
        $this->expectExceptionMessageIs('The answer is not one of the age brackets offered.');

        AgeBrackets::quebec()->choose($answer);
    }

    public function testTheBracketsSeparateZeroAndTheirThresholds(): void
    {
        $brackets = AgeBrackets::quebec();

        self::assertTrue($brackets->separates(0));
        self::assertTrue($brackets->separates(14));
        self::assertTrue($brackets->separates(18));
        self::assertFalse($brackets->separates(16));
        self::assertFalse($brackets->separates(13));
    }
}
