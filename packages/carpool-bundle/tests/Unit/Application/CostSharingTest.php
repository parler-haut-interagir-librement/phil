<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit\Application;

use InvalidArgumentException;
use Phil\CarpoolBundle\Application\CostSharing;
use Phil\CarpoolBundle\Domain\Enum\Refusal;
use Phil\CarpoolBundle\Domain\Model\Area;
use Phil\CarpoolBundle\Domain\ValueObject\RideOffer;
use Phil\CarpoolBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\CarpoolBundle\Tests\Unit\Fixture\World;
use Phil\Money\Currency;
use Phil\Money\Exception\MoneyException;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CostSharing::class)]
final class CostSharingTest extends TestCase
{
    use AssertsRefusal;

    private static function offer(Money $contribution, int $kilometers = 140, int $seats = 3): RideOffer
    {
        return new RideOffer(World::at('2027-04-10 06:30'), new Area('Rosemont'), 'Here', $seats, $kilometers, $contribution);
    }

    public function testTheDriverKeepsAShare(): void
    {
        $costs = new CostSharing('CAD', '0.54');

        self::assertTrue($costs->isOn());
        self::assertSame('75.60', $costs->ceiling(140)->toDecimal());
        self::assertSame('18.90', $costs->ceilingPerSeat(140, 3)->toDecimal(), 'four people on board share 75.60');
        self::assertSame('37.80', $costs->ceilingPerSeat(140, 1)->toDecimal());
        self::assertSame('37.80', $costs->ceilingPerSeat(140, 0)->toDecimal(), 'never fewer than one seat');
    }

    public function testTheCeilingIsExactToTheCent(): void
    {
        $costs = new CostSharing('CAD', '0.54');
        $costs->check(self::offer(World::dollars('18.90')));

        self::assertRefused(
            Refusal::TooMuch,
            static fn () => $costs->check(self::offer(World::dollars('18.91'))),
            ['%ceiling%' => '18.90', '%currency%' => 'CAD', '%kilometers%' => 140, '%seats%' => 3],
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function rates(): iterable
    {
        yield 'two decimals' => ['CAD', '0.54'];
        yield 'none' => ['JPY', '27'];
        yield 'three' => ['KWD', '0.125'];
        yield 'less than a cent a person' => ['CAD', '0.01'];
    }

    #[DataProvider('rates')]
    public function testAFullCarNeverReceivesMoreThanTheCostLessTheShareOfItsDriver(string $currency, string $rate): void
    {
        $costs = new CostSharing($currency, $rate);

        foreach ([1, 7, 143, 9999] as $kilometers) {
            foreach ([1, 2, 3, 7, 50] as $seats) {
                $each = $costs->ceilingPerSeat($kilometers, $seats)->minorUnits;
                $total = $costs->ceiling($kilometers)->minorUnits;

                self::assertLessThanOrEqual($total, $each * ($seats + 1));
                self::assertGreaterThan($total, ($each + 1) * ($seats + 1), 'rounded down by less than a unit');
            }
        }
    }

    public function testFreeRidesOnly(): void
    {
        $costs = new CostSharing('CAD', '0');

        self::assertFalse($costs->isOn());
        $costs->check(self::offer(World::dollars('0')));
        self::assertRefused(Refusal::NoCostSharing, static fn () => $costs->check(self::offer(World::dollars('0.01'))));
    }

    public function testAnotherCurrencyIsRefusedUnlessNothingIsAsked(): void
    {
        $costs = new CostSharing('CAD', '0.54');
        $costs->check(self::offer(Money::zero(Currency::of('EUR'))));

        self::assertRefused(Refusal::Amount, static fn () => $costs->check(self::offer(Money::ofDecimal('1.00', Currency::of('EUR')))));
    }

    public function testTheHighestRate(): void
    {
        self::assertSame(1_000_000_000, new CostSharing('CAD', '1000.00')->ceiling(RideOffer::MAX_DISTANCE)->minorUnits);

        $this->expectExceptionObject(new InvalidArgumentException('The rate per kilometre of phil_carpool is from 0 to 100000 of the smallest unit of its currency.'));
        new CostSharing('CAD', '1000.01');
    }

    public function testANegativeRateIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('is from 0 to 100000');
        new CostSharing('CAD', '-0.01');
    }

    public function testWhatIsNotAnAmountIsNamed(): void
    {
        foreach ([['ABC', '1'], ['CAD', '0.545'], ['JPY', '0.54'], ['CAD', 'a']] as [$currency, $rate]) {
            try {
                new CostSharing($currency, $rate);
                self::fail($currency.' '.$rate);
            } catch (InvalidArgumentException $exception) {
                self::assertSame(\sprintf('The rate per kilometre of phil_carpool, "%s %s", is not an amount.', $rate, $currency), $exception->getMessage());
                self::assertInstanceOf(MoneyException::class, $exception->getPrevious());
            }
        }
    }
}
