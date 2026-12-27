<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Tests\Unit\Application;

use Closure;
use DateTimeImmutable;
use Phil\CommerceBundle\Application\ConfiguredTaxRates;
use Phil\CommerceBundle\Application\TaxOrderProcessor;
use Phil\CommerceBundle\Domain\Model\Channel;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommercePosBundle\Application\OfflineSale;
use Phil\CommercePosBundle\Application\OfflineSales;
use Phil\CommercePosBundle\Application\RegisterCheckout;
use Phil\CommercePosBundle\Application\SaleTaxZones;
use Phil\CommercePosBundle\Domain\Model\CashSession;
use Phil\CommercePosBundle\Domain\Model\Register;
use Phil\CommercePosBundle\Domain\ValueObject\TaxZoneCode;
use Phil\CommercePosBundle\Tests\Unit\Support\Till;
use Phil\Ddd\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * The zone a sale is taxed in, rung up online or offline: its session's, else its register's, else its channel's.
 */
#[CoversClass(SaleTaxZones::class)]
#[CoversClass(TaxZoneCode::class)]
#[CoversClass(Register::class)]
#[CoversClass(CashSession::class)]
#[CoversClass(OfflineSales::class)]
#[CoversClass(RegisterCheckout::class)]
final class SaleTaxZonesTest extends TestCase
{
    private Till $till;

    private DateTimeImmutable $at;

    /** @var list<array{string, array<array-key, mixed>}> */
    private array $warnings = [];

    protected function setUp(): void
    {
        $log = function (string $message, array $context): void {
            $this->warnings[] = [$message, $context];
        };
        $logger = new class($log(...)) extends AbstractLogger {
            /**
             * @param Closure(string, array<array-key, mixed>): void $log
             */
            public function __construct(private readonly Closure $log)
            {
            }

            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                ($this->log)((\is_string($level) ? $level : '').': '.$message, $context);
            }
        };
        $this->till = new Till([new TaxOrderProcessor(new ConfiguredTaxRates(['standard' => ['AB' => ['GST' => '5'], 'ON' => ['HST' => '13'], 'NB' => ['HST' => '15']]]))], logger: $logger);
        $this->at = new DateTimeImmutable('2026-11-03 10:00:00');
    }

    #[DataProvider('zones')]
    public function testASaleIsTaxedInTheNearestZone(?string $session, ?string $register, ?string $channel, ?string $zone, int $total): void
    {
        $this->place($register, $channel);
        $shift = $this->open($session);
        $cart = $this->till->cart(['MUG' => 1]);
        $this->till->checkout->start($cart, $shift);
        $this->till->checkout->ring($cart, $shift, 'ada', $this->at);

        self::assertSame([$zone, $total], [$cart->taxZone(), $cart->total()->minorUnits]);

        $offline = $this->import($shift);

        self::assertSame([$zone, $total], [$offline->taxZone(), $offline->total()->minorUnits]);
        self::assertCount(null === $zone ? 1 : 0, $this->warnings);
    }

    /**
     * @return iterable<string, array{string|null, string|null, string|null, string|null, int}>
     */
    public static function zones(): iterable
    {
        yield 'the session first' => ['AB', 'ON', 'NB', 'AB', 1_260];
        yield 'then the register' => [null, 'ON', 'NB', 'ON', 1_356];
        yield 'then the channel' => [null, null, 'NB', 'NB', 1_380];
        yield 'the session alone' => ['AB', null, null, 'AB', 1_260];
        yield 'none' => [null, null, null, null, 1_200];
    }

    public function testARegisterMovedSinceTheSaleTaxesItWhereItWasRungUp(): void
    {
        $this->place('ON', null);
        $shift = $this->open();
        $this->till->registers->get('front')->sellIn('AB');

        self::assertSame('ON', $this->import($shift)->taxZone());
    }

    public function testARegisterGivenAZoneTaxesASessionOpenedWithoutOne(): void
    {
        $shift = $this->open();
        $this->till->registers->get('front')->sellIn('AB');

        self::assertSame('AB', $this->import($shift)->taxZone());
    }

    public function testAZoneChangedLaterLeavesASaleAsItWas(): void
    {
        $this->place('ON', null);
        $order = $this->import($this->open());
        $this->till->registers->get('front')->sellIn('AB');

        self::assertSame(['ON', 1_356], [$order->taxZone(), $order->total()->minorUnits]);
    }

    /**
     * A cart the application placed in a zone keeps it over the channel's, not over the till's.
     */
    public function testTheZoneOfTheCartComesBetweenTheTillAndTheChannel(): void
    {
        $this->place(null, 'NB');
        $shift = $this->open();
        $cart = $this->till->cart(['MUG' => 1]);
        $cart->changeTaxZone('ON');

        $this->till->checkout->start($cart, $shift);

        self::assertSame('ON', $cart->taxZone());

        $this->till->registers->get('front')->sellIn('AB');
        $this->till->checkout->start($cart, $shift);

        self::assertSame('AB', $cart->taxZone());
    }

    public function testARetiredRegisterStillTaxesItsOpenSession(): void
    {
        $shift = $this->open();
        $register = $this->till->registers->get('front');
        $register->sellIn('AB');
        $register->retire();

        $cart = $this->till->cart(['MUG' => 1]);
        $this->till->checkout->start($cart, $shift);

        self::assertSame('AB', $cart->taxZone());
    }

    public function testARegisterOrAChannelNoLongerStoredGivesNoZone(): void
    {
        $zones = new SaleTaxZones($this->till->pos, $this->till->channels);
        [$orphan] = CashSession::open(Register::of('gone', 'Gone', Currency::of('CAD')), 'ada', Money::of(0, Currency::of('CAD')), $this->at);
        $this->till->registers->get('front')->place(null, 'gone');

        self::assertSame([null, null, null], [$zones->ofTill($orphan), $zones->of($orphan), $zones->of($this->open())]);
    }

    public function testASaleWithoutAnyZoneIsImportedWithAWarningThatNamesTheRegisterOnly(): void
    {
        $this->import($this->open());

        self::assertSame([['warning: An offline sale of the register {register} was imported without tax: neither its session, the register nor its channel has a tax zone.', ['register' => 'front']]], $this->warnings);
    }

    public function testARegisterIsCreatedInAZoneAndLeavesIt(): void
    {
        $register = $this->till->registers->create('fair', 'Fair', Currency::of('CAD'), taxZone: 'ON');
        self::assertSame('ON', $register->taxZone());

        $register->sellIn(null);
        self::assertNull($register->taxZone());
    }

    public function testAZoneHasANameOfUpTo64Characters(): void
    {
        self::assertSame(str_repeat('é', 64), TaxZoneCode::checked(str_repeat('é', 64)));
        self::assertNull(TaxZoneCode::checked(null));
    }

    #[DataProvider('unreadableZones')]
    public function testAnUnreadableZoneIsRefused(string $zone): void
    {
        $this->expectExceptionObject(InvalidValue::because('A tax zone, when given, has a name of 1 to 64 characters.'));

        TaxZoneCode::checked($zone);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadableZones(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => [' '];
        yield 'too long' => [str_repeat('A', 65)];
    }

    public function testARegisterAndASessionRefuseAnUnreadableZone(): void
    {
        $refused = 0;

        foreach ([
            fn (): Register => $this->till->registers->create('fair', 'Fair', Currency::of('CAD'), taxZone: ''),
            fn () => $this->till->registers->get('front')->sellIn(''),
            fn (): CashSession => $this->open(''),
        ] as $attempt) {
            try {
                $attempt();
            } catch (InvalidValue) {
                ++$refused;
            }
        }

        self::assertSame(3, $refused);
    }

    private function place(?string $register, ?string $channel): void
    {
        $till = $this->till->registers->get('front');
        $till->sellIn($register);

        if (null !== $channel) {
            $this->till->channels->add(Channel::create('shop', 'Shop', Currency::of('CAD'), 'fr_CA', taxZone: $channel));
            $till->place(null, 'shop');
        }
    }

    private function open(?string $taxZone = null): CashSession
    {
        return $this->till->sessions->open('front', 'ada', Money::of(0, Currency::of('CAD')), $this->at, taxZone: $taxZone);
    }

    private function import(CashSession $session): Order
    {
        $this->till->offline->import(OfflineSale::fromArray([
            'id' => 'sale-1', 'session' => $session->id, 'by' => 'ada', 'rung_at' => '2026-11-03T09:30:00-05:00', 'total' => 1_200,
            'lines' => [['type' => 'product', 'id' => 'MUG', 'quantity' => 1]],
            'payments' => [['method' => 'debit', 'amount' => 1_200]],
        ]), $this->at);
        $order = $this->till->orders->find('sale-1');
        self::assertInstanceOf(Order::class, $order);

        return $order;
    }
}
