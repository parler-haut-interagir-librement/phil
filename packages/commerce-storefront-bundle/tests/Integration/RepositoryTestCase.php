<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Logging\Middleware;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceStorefrontBundle\Domain\Model\Cart;
use Phil\CommerceStorefrontBundle\Domain\Model\Checkout;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\EmailAddress;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\ShippingAddress;
use Phil\CommerceStorefrontBundle\Infrastructure\Doctrine\DoctrineCartRepository;
use Phil\CommerceStorefrontBundle\Infrastructure\Doctrine\DoctrineCheckoutRepository;
use Phil\CommerceStorefrontBundle\Infrastructure\Doctrine\DoctrineCustomerOrders;
use Phil\CommerceStorefrontBundle\Tests\Functional\App\TestKernel;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * The Doctrine adapters on a database of each kind: the idle carts, the checkouts due to be forgotten, and a
 * customer's orders — their own and those they claimed —, newest first, page after page.
 */
abstract class RepositoryTestCase extends TestCase
{
    private ?TestKernel $kernel = null;

    protected EntityManagerInterface $entityManager;

    /**
     * The database's URL, or `null` to skip the test.
     */
    abstract protected function url(): ?string;

    #[Override]
    protected function setUp(): void
    {
        $url = $this->url();

        if (null === $url) {
            self::markTestSkipped('No database to test on (phil-dev services up).');
        }

        $this->kernel = new TestKernel('test', false, $url);
        $this->kernel->boot();
        $this->kernel->resetDatabase();

        $entityManager = $this->kernel->getContainer()->get('test.entity_manager');
        $this->assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $this->entityManager = $entityManager;
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;
    }

    public function testTheIdleCartsAreThoseNeitherTouchedNorAtCheckout(): void
    {
        $repository = new DoctrineCartRepository($this->entityManager);
        $old = Cart::open(hash('sha256', 'old'), 'W-1', 'web', new DateTimeImmutable('2026-10-01 10:00'));
        $older = Cart::open(hash('sha256', 'older'), 'W-2', 'web', new DateTimeImmutable('2026-09-01 10:00'));
        $atCheckout = Cart::open(hash('sha256', 'checkout'), 'W-3', 'web', new DateTimeImmutable('2026-09-01 10:00'));
        $atCheckout->startCheckout(new DateTimeImmutable('2026-09-01 11:00'));

        $recent = Cart::open(hash('sha256', 'recent'), 'W-4', 'web', new DateTimeImmutable('2026-11-20 10:00'));

        foreach ([$old, $older, $atCheckout, $recent] as $cart) {
            $repository->add($cart);
        }

        $this->entityManager->flush();
        $this->entityManager->clear();

        $idle = $repository->idleSince(new DateTimeImmutable('2026-11-01 00:00'), 10);
        self::assertSame(['W-2', 'W-1'], array_map(static fn (Cart $cart): string => $cart->orderNumber, $idle));
        self::assertCount(1, $repository->idleSince(new DateTimeImmutable('2026-11-01 00:00'), 1));
        self::assertSame([], $repository->idleSince(new DateTimeImmutable('2026-09-01 10:00'), 10), 'A cart touched at the moment is not idle before it.');

        $found = $repository->find(hash('sha256', 'old'));
        self::assertInstanceOf(Cart::class, $found);
        $repository->remove($found);
        $this->entityManager->flush();
        self::assertNull($repository->find(hash('sha256', 'old')));
    }

    public function testTheCheckoutsDueAreThosePlacedBeforeAndNotForgotten(): void
    {
        $repository = new DoctrineCheckoutRepository($this->entityManager);
        $repository->add($this->placed('W-1', '2025-10-01 10:00'));
        $repository->add($this->placed('W-2', '2025-09-01 10:00'));

        $forgotten = $this->placed('W-3', '2025-08-01 10:00');
        $forgotten->forget(new DateTimeImmutable('2026-08-01 10:00'));

        $repository->add($forgotten);
        $repository->add($this->placed('W-4', '2026-11-01 10:00'));
        $repository->add(Checkout::start('W-5', new DateTimeImmutable('2025-01-01 10:00')));

        $this->entityManager->flush();
        $this->entityManager->clear();

        $due = $repository->placedBefore(new DateTimeImmutable('2026-01-01 00:00'), 10);
        self::assertSame(['W-2', 'W-1'], array_map(static fn (Checkout $checkout): string => $checkout->orderNumber, $due));
        self::assertCount(1, $repository->placedBefore(new DateTimeImmutable('2026-01-01 00:00'), 1));
        self::assertSame('buyer@example.com', $repository->find('W-1')?->email()?->value);
    }

    public function testAClaimLinkAndTheMomentItWasSentAreKept(): void
    {
        $repository = new DoctrineCheckoutRepository($this->entityManager);
        $sent = $this->placed('W-1', '2026-11-01 10:00');
        $sent->keepClaimLink('0123456789abcdef0123456789abcdef');
        $sent->claimLinkSent(new DateTimeImmutable('2026-11-01 10:05'));

        $repository->add($sent);
        $repository->add($this->placed('W-2', '2026-11-01 10:00'));

        $this->entityManager->flush();
        $this->entityManager->clear();

        self::assertSame('0123456789abcdef0123456789abcdef', $repository->find('W-1')?->claimLink());
        self::assertEquals(new DateTimeImmutable('2026-11-01 10:05'), $repository->find('W-1')->claimSentAt());
        self::assertNull($repository->find('W-2')?->claimLink());
        self::assertNull($repository->find('W-2')?->claimSentAt());
    }

    public function testACustomersOrdersComeNewestFirstPageAfterPage(): void
    {
        $this->order('A-1', 'ada', '2026-11-01 10:00');
        $this->order('A-3', 'ada', '2026-11-03 10:00');
        $this->order('A-2', 'ada', '2026-11-03 10:00');
        $this->order('L-1', 'linus', '2026-11-04 10:00');
        $this->order('G-1', null, '2026-11-02 10:00', claimedBy: 'ada');
        $this->order('G-2', null, '2026-11-05 10:00');
        $cart = Order::open('A-CART', Currency::of('CAD'));
        $cart->assignCustomer('ada');

        $this->entityManager->persist($cart);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $orders = new DoctrineCustomerOrders($this->entityManager);
        $numbers = static fn (string $customer, ?string $after, int $limit): array => array_map(static fn (Order $order): string => $order->number, $orders->ordersOf($customer, $after, $limit));

        self::assertSame(['A-3', 'A-2', 'G-1', 'A-1'], $numbers('ada', null, 10));
        self::assertSame(['A-3', 'A-2'], $numbers('ada', null, 2));
        self::assertSame(['G-1', 'A-1'], $numbers('ada', 'A-2', 2));
        self::assertSame(['A-2', 'G-1'], $numbers('ada', 'A-3', 2), 'Two orders of one moment come by number.');
        self::assertSame([], $numbers('ada', 'A-1', 10));
        self::assertSame(['L-1'], $numbers('linus', null, 10));
        self::assertSame([], $numbers('nobody', null, 10));
        self::assertSame(['A-3', 'A-2', 'G-1', 'A-1'], $numbers('ada', 'NOPE', 10), 'An unknown cursor starts at the top.');
        self::assertCount(1, $numbers('ada', null, 0));
        self::assertCount(4, $numbers('ada', null, 1_000));
    }

    public function testOrdersWhoseNumbersDifferByCaseHaveTheirOwnCheckout(): void
    {
        $this->order('A-1', null, '2026-12-01 10:00', 'ada');
        $this->order('a-1', null, '2026-12-01 11:00', 'linus');
        $this->entityManager->flush();
        $this->entityManager->clear();

        $orders = new DoctrineCustomerOrders($this->entityManager);
        $checkouts = new DoctrineCheckoutRepository($this->entityManager);

        foreach (['ada' => 'A-1', 'linus' => 'a-1'] as $customer => $number) {
            self::assertSame([$number], array_map(static fn (Order $order): string => $order->number, $orders->ordersOf($customer, null, 10)));
            self::assertSame($customer, $checkouts->find($number)?->claimedBy());
        }
    }

    public function testCustomersWhoseIdentifiersAreAlmostTheSameSeeTheirOwnOrdersOnly(): void
    {
        $this->order('UPPER', 'Ann', '2026-12-01 10:00');
        $this->order('LOWER', 'ann', '2026-12-01 11:00');
        $this->order('CLAIMED-UPPER', null, '2026-12-01 12:00', 'Ann');
        $this->order('CLAIMED-LOWER', null, '2026-12-01 13:00', 'ann');
        $this->order('CLAIMED-ACCENT', null, '2026-12-01 14:00', 'ánn');
        $this->order('CLAIMED-SPACE', null, '2026-12-01 15:00', 'ann ');
        $this->entityManager->flush();
        $this->entityManager->clear();

        $orders = new DoctrineCustomerOrders($this->entityManager);

        foreach ([
            'Ann' => ['CLAIMED-UPPER', 'UPPER'],
            'ann' => ['CLAIMED-LOWER', 'LOWER'],
            'ánn' => ['CLAIMED-ACCENT'],
            'ann ' => ['CLAIMED-SPACE'],
            'ANN' => [],
        ] as $customer => $numbers) {
            self::assertSame($numbers, array_map(static fn (Order $order): string => $order->number, $orders->ordersOf($customer, null, 10)), \sprintf('"%s"', $customer));
        }
    }

    /**
     * Read among those of two thousand other customers, the orders of one do not go through a whole table.
     */
    protected function assertCustomerOrdersUseIndexes(string $wholeTable): void
    {
        $this->order('T', 'ada', '2026-11-01 10:00');
        $this->order('U', null, '2026-11-02 10:00', claimedBy: 'ada');
        $this->order('V', null, '2026-11-03 10:00', claimedBy: 'other');
        $this->entityManager->flush();
        $this->entityManager->clear();

        $connection = $this->entityManager->getConnection();
        $this->multiply('phil_commerce_order', 'number', ['customer']);
        $this->multiply('phil_storefront_checkout', 'order_number', ['claimed_by', 'idempotency_key']);

        $recorder = new class extends AbstractLogger {
            /** @var list<array{string, list<mixed>}> */
            public array $queries = [];

            #[Override]
            public function log($level, string|Stringable $message, array $context = []): void
            {
                if (\is_string($context['sql'] ?? null)) {
                    $this->queries[] = [$context['sql'], \is_array($context['params'] ?? null) ? array_values($context['params']) : []];
                }
            }
        };
        $parameters = new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql'])->parse((string) $this->url());
        $logged = DriverManager::getConnection($parameters, new Configuration()->setMiddlewares([new Middleware($recorder)]));
        $orders = new DoctrineCustomerOrders(new EntityManager($logged, $this->entityManager->getConfiguration()));

        self::assertSame(['U', 'T'], array_map(static fn (Order $order): string => $order->number, $orders->ordersOf('ada', null, 10)));
        foreach ($recorder->queries as [$sql, $parameters]) {
            $plan = json_encode($connection->fetchAllAssociative('EXPLAIN '.$sql, $parameters), \JSON_THROW_ON_ERROR);
            self::assertStringNotContainsString($wholeTable, $plan, $sql);
        }

        $logged->close();
    }

    /**
     * Copies the row V of a table 2,047 times, the columns given made unique in each copy.
     *
     * @param list<string> $unique
     */
    private function multiply(string $table, string $key, array $unique): void
    {
        $connection = $this->entityManager->getConnection();
        $row = $connection->fetchAssociative(\sprintf('SELECT * FROM %s WHERE %s = ?', $table, $key), ['V']);
        self::assertIsArray($row);
        $columns = array_keys($row);
        $quoted = implode(', ', array_map($connection->quoteSingleIdentifier(...), $columns));

        for ($i = 0; $i < 11; ++$i) {
            $values = array_map(static fn (string $column): string => match (true) {
                $column === $key => \sprintf("CONCAT(%s, '-%d')", $key, $i),
                \in_array($column, $unique, true) => \sprintf("CONCAT('copy-', %s, '-%d')", $key, $i),
                default => $connection->quoteSingleIdentifier($column),
            }, $columns);
            $connection->executeStatement(\sprintf("INSERT INTO %1\$s (%2\$s) SELECT %3\$s FROM %1\$s WHERE %4\$s LIKE 'V%%'", $table, $quoted, implode(', ', $values), $key));
        }

        // MySQL answers with rows, which are read before its next query.
        $connection->fetchAllAssociative(($connection->getDatabasePlatform() instanceof PostgreSQLPlatform ? 'ANALYZE ' : 'ANALYZE TABLE ').$table);
    }

    protected function placed(string $number, string $at): Checkout
    {
        $checkout = Checkout::start($number, new DateTimeImmutable($at));
        $checkout->describe(EmailAddress::of('buyer@example.com'), ShippingAddress::of('Ada', '1 Main', null, 'Montreal', 'QC', null, 'CA'), false);
        $checkout->place('key-'.bin2hex($number).'-0123456789', 'card', new DateTimeImmutable($at));

        return $checkout;
    }

    private function order(string $number, ?string $customer, string $at, ?string $claimedBy = null): void
    {
        $order = Order::open($number, Currency::of('CAD'));
        $order->add(Sellable::of(SellableReference::of('product', 'MAP'), 'Map', Money::of(500, Currency::of('CAD')), 'goods'), 1, Money::of(500, Currency::of('CAD')));
        $order->assignCustomer($customer);
        $order->place(new DateTimeImmutable($at));

        $this->entityManager->persist($order);

        if (null !== $claimedBy) {
            $checkout = $this->placed($number, $at);
            $checkout->claim($claimedBy, new DateTimeImmutable($at));
            $this->entityManager->persist($checkout);
        }
    }
}
