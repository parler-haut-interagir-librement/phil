<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Tests\Unit\Domain;

use Phil\CommerceLogisticsBundle\Domain\Carrier\Box;
use Phil\CommerceLogisticsBundle\Domain\Carrier\BoxFit;
use Phil\CommerceLogisticsBundle\Domain\Carrier\Parcel;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Box::class)]
#[CoversClass(BoxFit::class)]
final class BoxTest extends TestCase
{
    public function testTheLimitItselfFitsAndAGramMoreDoesNot(): void
    {
        $box = Box::of('Medium', 10_000);

        self::assertSame(BoxFit::Within, $box->fit(Parcel::of(9_999)));
        self::assertSame(BoxFit::Within, $box->fit(Parcel::of(10_000)));
        self::assertSame(BoxFit::Overweight, $box->fit(Parcel::of(10_001)));
    }

    public function testABoxWithoutLimitLeavesTheFitUnknown(): void
    {
        $box = Box::of('Unmeasured');

        self::assertNull($box->maximumGrams);
        self::assertSame(BoxFit::Unknown, $box->fit(Parcel::of(1)));
        self::assertSame(BoxFit::Unknown, $box->fit(Parcel::of(1_000_000)));
    }

    public function testTheExtremesAreAccepted(): void
    {
        self::assertSame(1, Box::of('B', 1)->maximumGrams);
        self::assertSame(1_000_000, Box::of(str_repeat('é', 64), 1_000_000)->maximumGrams);
        self::assertSame('B', Box::of('B', 1)->name);
    }

    /**
     * @return iterable<string, array{string, int|null}>
     */
    public static function refused(): iterable
    {
        yield 'empty name' => ['', 1];
        yield 'blank name' => ['  ', 1];
        yield 'name too long' => [str_repeat('é', 65), 1];
        yield 'zero grams' => ['Box', 0];
        yield 'too heavy' => ['Box', 1_000_001];
    }

    #[DataProvider('refused')]
    public function testANameOrLimitOutOfRangeIsRefused(string $name, ?int $grams): void
    {
        $this->expectException(InvalidValue::class);

        Box::of($name, $grams);
    }

    public function testTheMessagesNameWhatIsRefused(): void
    {
        $this->expectExceptionMessageIsOrContains('A box carries 1 to 1000000 grams at most; 0 is refused.');

        Box::of('Box', 0);
    }

    public function testTheNameMessage(): void
    {
        $this->expectExceptionMessageIsOrContains('A box is named in 1 to 64 characters.');

        Box::of('', 1);
    }
}
