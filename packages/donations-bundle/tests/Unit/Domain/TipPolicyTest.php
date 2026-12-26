<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Domain;

use Phil\DonationsBundle\Domain\Exception\DonationRefused;
use Phil\DonationsBundle\Domain\Fund\TipPolicy;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TipPolicy::class)]
#[CoversClass(DonationRefused::class)]
final class TipPolicyTest extends TestCase
{
    public function testNoneOffersNothing(): void
    {
        $tips = TipPolicy::none();

        self::assertFalse($tips->isOffered());
        self::assertSame([], $tips->suggestionsFor($this->cad(5_000)));
    }

    public function testTheSuggestionsStartAtZeroAndRoundHalfUp(): void
    {
        $tips = TipPolicy::suggesting([5, 10, 15]);

        self::assertTrue($tips->isOffered());
        self::assertSame([0, 102, 205, 307], $this->minor($tips->suggestionsFor($this->cad(2_045))));
    }

    public function testATipEqualToTheOneBeforeIsLeftOut(): void
    {
        self::assertSame([0, 1, 2], $this->minor(TipPolicy::suggesting([5, 10, 15])->suggestionsFor($this->cad(10))));
        self::assertSame([0], $this->minor(TipPolicy::suggesting([1])->suggestionsFor($this->cad(49))));
        self::assertSame([0, 1], $this->minor(TipPolicy::suggesting([1])->suggestionsFor($this->cad(50))));
    }

    public function testTheBoundsAreAccepted(): void
    {
        self::assertSame([1, 2, 3, 4, 30], TipPolicy::suggesting([1, 2, 3, 4, 30])->percents);
    }

    /**
     * @param list<int> $percents
     */
    #[DataProvider('refused')]
    public function testRefused(array $percents): void
    {
        $this->expectException(DonationRefused::class);

        TipPolicy::suggesting($percents);
    }

    /**
     * @return iterable<string, array{list<int>}>
     */
    public static function refused(): iterable
    {
        yield 'none' => [[]];
        yield 'six' => [[1, 2, 3, 4, 5, 6]];
        yield 'zero' => [[0, 5]];
        yield 'above thirty' => [[5, 31]];
        yield 'not rising' => [[10, 10]];
        yield 'falling' => [[10, 5]];
    }

    private function cad(int $minor): Money
    {
        return Money::of($minor, Currency::of('CAD'));
    }

    /**
     * @param list<Money> $amounts
     *
     * @return list<int>
     */
    private function minor(array $amounts): array
    {
        return array_map(static fn (Money $amount): int => $amount->minorUnits, $amounts);
    }
}
