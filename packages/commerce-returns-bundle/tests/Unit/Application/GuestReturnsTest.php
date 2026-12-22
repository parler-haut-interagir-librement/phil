<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\CommerceBundle\Application\Payments;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceReturnsBundle\Application\Contract\GuestContacts;
use Phil\CommerceReturnsBundle\Application\GuestReturnLinks;
use Phil\CommerceReturnsBundle\Application\GuestReturns;
use Phil\CommerceReturnsBundle\Application\Returns;
use Phil\CommerceReturnsBundle\Application\ReturnsGateway;
use Phil\CommerceReturnsBundle\Domain\Exception\ReturnRefused;
use Phil\CommerceReturnsBundle\Domain\Rma\ReturnReason;
use Phil\CommerceReturnsBundle\Domain\ValueObject\ReturnLine;
use Phil\CommerceReturnsBundle\Tests\Unit\Support\InMemoryOrders;
use Phil\CommerceReturnsBundle\Tests\Unit\Support\InMemoryPayments;
use Phil\CommerceReturnsBundle\Tests\Unit\Support\InMemoryReturns;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

#[CoversClass(GuestReturns::class)]
#[CoversClass(ReturnRefused::class)]
final class GuestReturnsTest extends TestCase
{
    private const string SECRET = 'a secret of thirty-two bytes ...';

    private InMemoryOrders $orders;

    private InMemoryReturns $returns;

    /** @var array<string, string> */
    private array $emails = [];

    private DateTimeImmutable $at;

    protected function setUp(): void
    {
        $this->orders = new InMemoryOrders();
        $this->returns = new InMemoryReturns();
        $this->at = new DateTimeImmutable('2026-12-06 10:00:00');
    }

    public function testAGuestTakesUpTheReturnOfOneOfHerTwoGamesFromTheLinkOfHerReceipt(): void
    {
        $this->order('A-1', 'ana@example.com');
        $guest = $this->service();

        $token = $guest->open('A-1', 'ana@example.com', $this->at);
        $return = $guest->request($token, [['line' => 'product:GAME-A', 'quantity' => 1, 'reason' => ReturnReason::ChangedMind]], $this->at);

        self::assertSame('A-1', $guest->order($token, $this->at)->number);
        self::assertSame([$return], $guest->returns($token, $this->at->modify('+59 minutes')));
        self::assertSame(['product:GAME-A'], array_map(static fn (ReturnLine $line): string => $line->line, $return->lines()));

        // The second game stays returnable, apart from the first.
        $second = $guest->request($token, [['line' => 'product:GAME-B', 'quantity' => 1, 'reason' => ReturnReason::Defective]], $this->at);
        self::assertSame([$return, $second], $guest->returns($token, $this->at));
    }

    public function testTheAddressIsComparedTrimmedAndInLowerCase(): void
    {
        $this->order('A-1', ' Élise@Exemple.CA ');

        self::assertNotSame('', $this->service()->open('A-1', 'élise@exemple.ca', $this->at));
        self::assertNotSame('', $this->service()->open('A-1', "\tÉLISE@exemple.ca\n", $this->at));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusals(): iterable
    {
        yield 'an unknown order' => ['Z-9', 'ana@example.com'];
        yield 'a wrong address' => ['A-1', 'bob@example.com'];
        yield 'an address close to it' => ['A-1', 'ana@example.co'];
        yield 'an order bought with an account' => ['B-2', 'ben@example.com'];
        yield 'an order with no address' => ['C-3', ''];
    }

    #[DataProvider('refusals')]
    public function testAWrongAddressGetsTheSameRefusalAsAnUnknownOrder(string $number, string $email): void
    {
        $this->order('A-1', 'ana@example.com');
        $this->order('B-2', 'ben@example.com', 'customer-7');
        $this->order('C-3');

        $this->expectExceptionObject(ReturnRefused::guestNotFound());
        $this->expectExceptionMessageIsOrContains('No order bought without an account matches this number and this email address.');

        $this->service()->open($number, $email, $this->at);
    }

    public function testALinkOpensTheOrderForItsMinutesOnly(): void
    {
        $this->order('A-1', 'ana@example.com');
        $guest = $this->service(30);
        $token = $guest->open('A-1', 'ana@example.com', $this->at);

        self::assertSame('A-1', $guest->order($token, $this->at->modify('+29 minutes 59 seconds'))->number);

        $this->expectExceptionObject(ReturnRefused::guestLinkInvalid());
        $this->expectExceptionMessageIsOrContains('This return link is wrong or expired: ask for a new one with the order number and the email address.');

        $guest->order($token, $this->at->modify('+30 minutes'));
    }

    public function testALinkClosesWhenTheOrdersAddressChanges(): void
    {
        $this->order('A-1', 'ana@example.com');
        $token = $this->service()->open('A-1', 'ana@example.com', $this->at);

        $this->emails['A-1'] = 'Ana@Example.com';
        self::assertSame('A-1', $this->service()->order($token, $this->at)->number);

        $this->emails['A-1'] = 'bob@example.com';
        $this->expectExceptionObject(ReturnRefused::guestLinkInvalid());

        $this->service()->request($token, [['line' => 'product:GAME-A', 'quantity' => 1, 'reason' => ReturnReason::ChangedMind]], $this->at);
    }

    public function testALinkOpensForADayByDefault(): void
    {
        $this->order('A-1', 'ana@example.com');
        $guest = new GuestReturns($this->orders, $this->returns, $this->returnsService(), $this->contacts(), new GuestReturnLinks(self::SECRET));
        $token = $guest->open('A-1', 'ana@example.com', $this->at);

        self::assertSame('A-1', $guest->order($token, $this->at->modify('+1439 minutes'))->number);

        $this->expectExceptionObject(ReturnRefused::guestLinkInvalid());

        $guest->order($token, $this->at->modify('+1440 minutes'));
    }

    public function testALinkOpensForItsMinutesAcrossTheEndOfDaylightSavingTime(): void
    {
        $at = new DateTimeImmutable('2026-11-01 01:30:00', new DateTimeZone('America/Toronto'));
        $this->order('A-1', 'ana@example.com');
        $token = $this->service()->open('A-1', 'ana@example.com', $at);

        self::assertSame($at->getTimestamp() + 3_600, (int) explode('.', $token)[1]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badLinks(): iterable
    {
        yield 'not a link' => ['nothing'];
        yield 'another order bought with an account' => ['B-2'];
        yield 'an order gone' => ['GONE'];
    }

    #[DataProvider('badLinks')]
    public function testALinkThatOpensNoGuestOrderIsRefused(string $signed): void
    {
        $this->order('B-2', 'ben@example.com', 'customer-7');
        $this->emails['GONE'] = 'ben@example.com';
        $token = 'nothing' === $signed ? $signed : new GuestReturnLinks(self::SECRET)->sign($signed, 'ben@example.com', $this->at->modify('+1 hour'));

        $this->expectExceptionObject(ReturnRefused::guestLinkInvalid());

        $this->service()->returns($token, $this->at);
    }

    public function testABadLinkAsksForNoReturn(): void
    {
        try {
            $this->service()->request('nothing', [['line' => 'product:GAME-A', 'quantity' => 1, 'reason' => ReturnReason::ChangedMind]], $this->at);
            self::fail('A bad link asked for a return.');
        } catch (ReturnRefused $returnRefused) {
            self::assertEquals(ReturnRefused::guestLinkInvalid(), $returnRefused);
        }

        self::assertSame([], $this->returns->returns);
    }

    public function testEachOrderIsHeldToTheRateLimiterBeforeAnythingIsRead(): void
    {
        $this->order('A-1', 'ana@example.com');
        $this->order('D-4', 'dan@example.com');
        $guest = $this->service(limiter: $this->limiter(1));

        try {
            $guest->open('A-1', 'bob@example.com', $this->at);
            self::fail('A wrong address opened the order.');
        } catch (ReturnRefused $returnRefused) {
            self::assertEquals(ReturnRefused::guestNotFound(), $returnRefused);
        }

        self::assertNotSame('', $guest->open('D-4', 'dan@example.com', $this->at));

        $this->expectExceptionObject(ReturnRefused::tooManyRequests());

        $guest->open('A-1', 'ana@example.com', $this->at);
    }

    public function testWithTheLimiterOfTheReturnsOpeningAndAskingShareTheOrdersBudget(): void
    {
        $this->order('A-1', 'ana@example.com');
        $limiter = $this->limiter(2);
        $guest = $this->service(limiter: $limiter, returns: $this->returnsService($limiter));
        $token = $guest->open('A-1', 'ana@example.com', $this->at);
        $guest->request($token, [['line' => 'product:GAME-A', 'quantity' => 1, 'reason' => ReturnReason::ChangedMind]], $this->at);

        $this->expectExceptionObject(ReturnRefused::tooManyRequests());

        $guest->open('A-1', 'ana@example.com', $this->at);
    }

    private function service(int $linkMinutes = 60, ?RateLimiterFactory $limiter = null, ?Returns $returns = null): GuestReturns
    {
        return new GuestReturns($this->orders, $this->returns, $returns ?? $this->returnsService(), $this->contacts(), new GuestReturnLinks(self::SECRET), $linkMinutes, $limiter);
    }

    private function returnsService(?RateLimiterFactory $limiter = null): Returns
    {
        return new Returns($this->orders, $this->returns, new Payments([new ReturnsGateway()], new InMemoryPayments()), limiter: $limiter);
    }

    private function limiter(int $limit): RateLimiterFactory
    {
        return new RateLimiterFactory(['id' => 'guest_returns', 'policy' => 'fixed_window', 'limit' => $limit, 'interval' => '1 hour'], new InMemoryStorage());
    }

    private function contacts(): GuestContacts
    {
        return new readonly class($this->emails) implements GuestContacts {
            /**
             * @param array<string, string> $emails
             */
            public function __construct(private array $emails)
            {
            }

            #[Override]
            public function emailOf(string $orderNumber): ?string
            {
                return $this->emails[$orderNumber] ?? null;
            }
        };
    }

    /**
     * Two games, bought as a guest unless a customer is named.
     */
    private function order(string $number, ?string $email = null, ?string $customer = null): void
    {
        $cad = Currency::of('CAD');
        $order = Order::open($number, $cad);

        foreach (['GAME-A', 'GAME-B'] as $game) {
            $order->add(Sellable::of(SellableReference::of('product', $game), $game, Money::of(4_000, $cad), 'standard'), 1, Money::of(4_000, $cad));
        }

        $order->assignCustomer($customer);
        $order->place($this->at);

        $this->orders->add($order);

        if (null !== $email) {
            $this->emails[$number] = $email;
        }
    }
}
