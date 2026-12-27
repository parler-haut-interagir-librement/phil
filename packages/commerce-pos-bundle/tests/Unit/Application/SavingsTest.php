<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\CommercePosBundle\Application\Contract\ReferencePrices;
use Phil\CommercePosBundle\Application\RegisterCheckout;
use Phil\CommercePosBundle\Application\SaleTaxZones;
use Phil\CommercePosBundle\Domain\Model\CashSession;
use Phil\CommercePosBundle\Domain\Model\RegisterSale;
use Phil\CommercePosBundle\Tests\Unit\Support\Till;
use Phil\Ddd\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * "You save" on the receipt: what the prices struck through took off, kept with the sale and never taken off again.
 */
#[CoversClass(RegisterCheckout::class)]
#[CoversClass(RegisterSale::class)]
final class SavingsTest extends TestCase
{
    private Till $till;

    private DateTimeImmutable $at;

    private CashSession $session;

    #[Override]
    protected function setUp(): void
    {
        $this->till = new Till();
        $this->at = new DateTimeImmutable('2026-11-24 14:00:00');
        $this->session = $this->till->sessions->open('front', 'ada', $this->cad(0), $this->at);
    }

    public function testAGameAt42InsteadOf50SavesItsDifferenceTimesItsQuantity(): void
    {
        $order = $this->till->cart(['GAME' => 2, 'TEA' => 1]);

        $sale = $this->checkout(['GAME' => $this->cad(5_000)])->ring($order, $this->session, 'ada', $this->at);

        self::assertSame(1_600, $sale->savings()->minorUnits);
        self::assertSame('CAD', $sale->savings()->currency->code);
        // The price already includes the reduction: neither the lines nor the total change.
        self::assertSame([8_899, 8_899, []], [$order->itemsTotal()->minorUnits, $order->total()->minorUnits, $order->adjustments()]);
        self::assertSame(1_600, $this->till->pos->salesOf($this->session->id)[0]->savings()->minorUnits);
    }

    public function testAReferenceNotAboveThePriceOrInAnotherCurrencySavesNothing(): void
    {
        $order = $this->till->cart(['GAME' => 1, 'TEA' => 1, 'MUG' => 1]);

        $sale = $this->checkout(['GAME' => $this->cad(4_200), 'TEA' => $this->cad(400), 'MUG' => Money::of(5_000, Currency::of('USD'))])->ring($order, $this->session, 'ada', $this->at);

        self::assertSame(0, $sale->savings()->minorUnits);
    }

    public function testOneCentAboveThePriceIsSaved(): void
    {
        $sale = $this->checkout(['GAME' => $this->cad(4_201)])->ring($this->till->cart(['GAME' => 1]), $this->session, 'ada', $this->at);

        self::assertSame(1, $sale->savings()->minorUnits);
    }

    public function testWithoutReferencePricesNothingIsSaved(): void
    {
        $sale = $this->till->checkout->ring($this->till->cart(['GAME' => 1]), $this->session, 'ada', $this->at);

        self::assertSame(0, $sale->savings()->minorUnits);
    }

    public function testTheReferenceIsAskedOfTheLinesAsPlaced(): void
    {
        $prices = new class implements ReferencePrices {
            /** @var list<string> */
            public array $asked = [];

            #[Override]
            public function referenceUnitPrice(OrderLine $line, Order $order): ?Money
            {
                $this->asked[] = $order->number.' '.$order->state()->value.' '.$line->reference->id;

                return null;
            }
        };
        $checkout = new RegisterCheckout($this->till->modifier, $this->till->orders, $this->till->registers, $this->till->pos, new SaleTaxZones($this->till->pos, $this->till->channels), 'Tip', $prices);

        $checkout->ring($this->till->cart(['GAME' => 1, 'TEA' => 1]), $this->session, 'ada', $this->at);

        self::assertSame(['A-1 placed GAME', 'A-1 placed TEA'], $prices->asked);
    }

    public function testASaleSavesZeroOrMoreInTheSessionsCurrency(): void
    {
        self::assertSame(0, RegisterSale::of('A-1', $this->session, 'ada', $this->at, null, null, $this->cad(0))->savings()->minorUnits);

        foreach ([$this->cad(-1), Money::of(1, Currency::of('USD'))] as $savings) {
            try {
                RegisterSale::of('A-1', $this->session, 'ada', $this->at, null, null, $savings);
                self::fail('A saving was accepted.');
            } catch (InvalidValue $invalid) {
                self::assertSame('The savings of the sale A-1 are zero or more, in CAD.', $invalid->getMessage());
            }
        }
    }

    /**
     * @param array<string, Money> $references product => reference unit price
     */
    private function checkout(array $references): RegisterCheckout
    {
        $prices = new readonly class($references) implements ReferencePrices {
            /**
             * @param array<string, Money> $references
             */
            public function __construct(
                private array $references,
            ) {
            }

            #[Override]
            public function referenceUnitPrice(OrderLine $line, Order $order): ?Money
            {
                return $this->references[$line->reference->id] ?? null;
            }
        };

        return new RegisterCheckout($this->till->modifier, $this->till->orders, $this->till->registers, $this->till->pos, new SaleTaxZones($this->till->pos, $this->till->channels), 'Tip', $prices);
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }
}
