<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Application\ConfiguredTaxRates;
use Phil\CommerceBundle\Application\TaxOrderProcessor;
use Phil\CommerceBundle\Domain\Adjustment\AdjustmentType;
use Phil\CommerceBundle\Domain\Model\Channel;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\Adjustment;
use Phil\CommercePosBundle\Application\OfflineSale;
use Phil\CommercePosBundle\Application\OfflineSales;
use Phil\CommercePosBundle\Domain\Model\ImportedSale;
use Phil\CommercePosBundle\Tests\Unit\Support\Till;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A sale rung up offline is taxed as the register taxed it: in the zone of its channel, as its session sells.
 */
#[CoversClass(OfflineSales::class)]
final class OfflineSaleTaxTest extends TestCase
{
    private const array RATES = ['standard' => [
        'AB' => ['GST' => '5'],
        'BC' => ['GST' => '5', 'PST' => '7'],
        'MB' => ['GST' => '5', 'RST' => '7'],
        'NB' => ['HST' => '15'],
        'NL' => ['HST' => '15'],
        'NS' => ['HST' => '14'],
        'NT' => ['GST' => '5'],
        'NU' => ['GST' => '5'],
        'ON' => ['HST' => '13'],
        'PE' => ['HST' => '15'],
        'QC' => ['GST' => '5', 'QST' => '9.975'],
        'SK' => ['GST' => '5', 'PST' => '6'],
        'YT' => ['GST' => '5'],
    ]];

    private Till $till;

    private DateTimeImmutable $at;

    protected function setUp(): void
    {
        $this->till = new Till([new TaxOrderProcessor(new ConfiguredTaxRates(self::RATES))]);
        $this->at = new DateTimeImmutable('2026-11-03 10:00:00');
    }

    /**
     * @param array<string, int> $added    the taxes added to a 12.00 mug
     * @param array<string, int> $included the taxes taken out of its 12.00
     */
    #[DataProvider('provinces')]
    public function testASaleIsTaxedInTheZoneOfItsChannel(string $zone, array $added, array $included): void
    {
        $this->sellIn($zone);
        $total = 1_200 + array_sum($added);

        [$imported, $order] = $this->import(false, $total);

        self::assertSame([$added, $total, 0], [$this->taxes($order), $order->total()->minorUnits, $imported->discrepancy->minorUnits]);
        self::assertTrue($this->till->payments->summary($order)->payable()->isZero());
    }

    /**
     * @param array<string, int> $added    the taxes added to a 12.00 mug
     * @param array<string, int> $included the taxes taken out of its 12.00
     */
    #[DataProvider('provinces')]
    public function testASaleOfASessionAtPricesWithTaxesHoldsThem(string $zone, array $added, array $included): void
    {
        $this->sellIn($zone);

        [$imported, $order] = $this->import(true, 1_200);

        self::assertSame([$included, array_sum($included), 1_200, 0], [$this->taxes($order), $order->includedTax()->minorUnits, $order->total()->minorUnits, $imported->discrepancy->minorUnits]);
    }

    /**
     * @return iterable<string, array{string, array<string, int>, array<string, int>}>
     */
    public static function provinces(): iterable
    {
        yield 'Alberta' => ['AB', ['GST' => 60], ['GST' => 57]];
        yield 'British Columbia' => ['BC', ['GST' => 60, 'PST' => 84], ['GST' => 54, 'PST' => 75]];
        yield 'Manitoba' => ['MB', ['GST' => 60, 'RST' => 84], ['GST' => 54, 'RST' => 75]];
        yield 'New Brunswick' => ['NB', ['HST' => 180], ['HST' => 156]];
        yield 'Newfoundland and Labrador' => ['NL', ['HST' => 180], ['HST' => 156]];
        yield 'Nova Scotia' => ['NS', ['HST' => 168], ['HST' => 147]];
        yield 'Northwest Territories' => ['NT', ['GST' => 60], ['GST' => 57]];
        yield 'Nunavut' => ['NU', ['GST' => 60], ['GST' => 57]];
        yield 'Ontario' => ['ON', ['HST' => 156], ['HST' => 138]];
        yield 'Prince Edward Island' => ['PE', ['HST' => 180], ['HST' => 156]];
        yield 'Quebec' => ['QC', ['GST' => 60, 'QST' => 120], ['GST' => 52, 'QST' => 104]];
        yield 'Saskatchewan' => ['SK', ['GST' => 60, 'PST' => 72], ['GST' => 54, 'PST' => 65]];
        yield 'Yukon' => ['YT', ['GST' => 60], ['GST' => 57]];
    }

    public function testAChannelClosedSinceTheSaleStillTaxesIt(): void
    {
        $this->sellIn('QC')->close();

        [, $order] = $this->import(false, 1_380);

        self::assertSame(['GST' => 60, 'QST' => 120], $this->taxes($order));
    }

    /**
     * Without a zone, a register that charged taxes shows a difference to review, never a silent agreement.
     */
    #[DataProvider('channelsWithoutAZone')]
    public function testARegisterWithoutAZoneSellsWithoutTax(?string $channel): void
    {
        $this->till->channels->add(Channel::create('bare', 'Bare', Currency::of('CAD'), 'fr_CA'));
        $this->till->registers->get('front')->place(null, $channel);

        [$imported, $order] = $this->import(false, 1_380);

        self::assertSame([[], null, $channel, -180], [$this->taxes($order), $order->taxZone(), $order->channel(), $imported->discrepancy->minorUnits]);
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function channelsWithoutAZone(): iterable
    {
        yield 'no channel' => [null];
        yield 'a channel without a zone' => ['bare'];
        yield 'a channel the core does not know' => ['label'];
    }

    private function sellIn(string $zone): Channel
    {
        $channel = Channel::create('shop', 'Shop', Currency::of('CAD'), 'fr_CA', taxZone: $zone);
        $this->till->channels->add($channel);
        $this->till->registers->get('front')->place(null, 'shop');

        return $channel;
    }

    /**
     * A 12.00 mug, paid by debit.
     *
     * @return array{ImportedSale, Order}
     */
    private function import(bool $taxIncluded, int $total): array
    {
        $session = $this->till->sessions->open('front', 'ada', Money::of(0, Currency::of('CAD')), $this->at, $taxIncluded);
        [$imported] = $this->till->offline->import(OfflineSale::fromArray([
            'id' => 'sale-1', 'session' => $session->id, 'by' => 'ada', 'rung_at' => '2026-11-03T09:30:00-05:00', 'total' => $total,
            'lines' => [['type' => 'product', 'id' => 'MUG', 'quantity' => 1]],
            'payments' => [['method' => 'debit', 'amount' => $total]],
        ]), $this->at);
        $order = $this->till->orders->find('sale-1');
        self::assertInstanceOf(Order::class, $order);

        return [$imported, $order];
    }

    /**
     * @return array<string, int> the code of each tax → its amount
     */
    private function taxes(Order $order): array
    {
        return array_column(array_map(static fn (Adjustment $tax): array => [$tax->label, $tax->amount->minorUnits], $order->adjustments(AdjustmentType::Tax)), 1, 0);
    }
}
