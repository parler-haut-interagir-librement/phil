<?php

declare(strict_types=1);

namespace Phil\AgeGate\Tests\Unit;

use Phil\AgeGate\AgeBracket;
use Phil\AgeGate\Exception\InvalidAgeBracket;
use Phil\AgeGate\Exception\InvalidAgeSignal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AgeBracket::class)]
#[CoversClass(InvalidAgeBracket::class)]
#[CoversClass(InvalidAgeSignal::class)]
final class AgeBracketTest extends TestCase
{
    public function testABracketKeepsItsEnds(): void
    {
        $bracket = AgeBracket::between(14, 17);

        self::assertSame(14, $bracket->minimum);
        self::assertSame(17, $bracket->maximum);
        self::assertSame('14-17', $bracket->key());
        self::assertSame('18+', AgeBracket::between(18, null)->key());
        self::assertSame('0-0', AgeBracket::between(0, 0)->key());
        self::assertSame('150+', AgeBracket::between(150, null)->key());
        self::assertSame('150-150', AgeBracket::between(150, 150)->key());
    }

    /**
     * @return iterable<string, array{int, int|null, string}>
     */
    public static function outOfRange(): iterable
    {
        yield 'a negative minimum' => [-1, 5, '-1 to 5'];
        yield 'a minimum over 150' => [151, null, '151 to no maximum'];
        yield 'a maximum below the minimum' => [14, 13, '14 to 13'];
        yield 'a maximum over 150' => [14, 151, '14 to 151'];
    }

    #[DataProvider('outOfRange')]
    public function testABracketOutOfRangeIsRefused(int $minimum, ?int $maximum, string $quoted): void
    {
        $this->expectException(InvalidAgeBracket::class);
        $this->expectExceptionMessageIs('An age bracket runs within 0 to 150 years, its maximum not below its minimum: '.$quoted.' is not one.');

        AgeBracket::between($minimum, $maximum);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function keys(): iterable
    {
        yield 'a closed bracket' => ['14-17'];
        yield 'an open bracket' => ['18+'];
        yield 'from zero' => ['0-13'];
        yield 'three digits' => ['100-150'];
    }

    #[DataProvider('keys')]
    public function testAKeyReadsBackAsItWasWritten(string $key): void
    {
        self::assertSame($key, AgeBracket::fromKey($key)->key());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badKeys(): iterable
    {
        $form = 'the bracket is not written "14-17" nor "18+"';
        $range = 'the bracket is out of range';

        yield 'empty' => ['', $form];
        yield 'a leading zero' => ['014-17', $form];
        yield 'a leading zero at the end' => ['14-017', $form];
        yield 'four digits' => ['1000+', $form];
        yield 'a sign' => ['-1-5', $form];
        yield 'a space' => ['14 - 17', $form];
        yield 'a trailing line' => ["18+\n", $form];
        yield 'a leading text' => ['x14-17', $form];
        yield 'both ends and a plus' => ['14-17+', $form];
        yield 'a minimum alone' => ['14', $form];
        yield 'reversed' => ['17-14', $range];
        yield 'too old' => ['151+', $range];
    }

    #[DataProvider('badKeys')]
    public function testAMalformedKeyIsRefused(string $key, string $why): void
    {
        $this->expectException(InvalidAgeSignal::class);
        $this->expectExceptionMessageIs('The stored age signal is malformed: '.$why.'.');

        AgeBracket::fromKey($key);
    }

    public function testABracketReachesAnAgeWhenItsMinimumDoes(): void
    {
        $teen = AgeBracket::between(14, 17);

        self::assertTrue($teen->reaches(14));
        self::assertTrue($teen->reaches(13));
        self::assertFalse($teen->reaches(18));
        self::assertNull($teen->reaches(16));
        self::assertNull($teen->reaches(17));
        self::assertNull(AgeBracket::between(14, null)->reaches(18));
        self::assertTrue(AgeBracket::between(18, null)->reaches(18));
    }
}
