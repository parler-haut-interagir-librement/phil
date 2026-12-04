<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\OptimisticLockException;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\CommerceBundle\Application\Payments;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceReturnsBundle\Application\Returns;
use Phil\CommerceReturnsBundle\Application\ReturnsGateway;
use Phil\CommerceReturnsBundle\Domain\Exception\ReturnRefused;
use Phil\CommerceReturnsBundle\Domain\Model\ReturnOrderLock;
use Phil\CommerceReturnsBundle\Domain\Model\ReturnRequest;
use Phil\CommerceReturnsBundle\Domain\Rma\ReturnReason;
use Phil\CommerceReturnsBundle\Infrastructure\Doctrine\DoctrineReturnRepository;
use Phil\CommerceReturnsBundle\Tests\Unit\Support\InMemoryOrders;
use Phil\CommerceReturnsBundle\Tests\Unit\Support\InMemoryPayments;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Two requests of one order made at once, each in its own entity manager on its own connection to one SQLite file:
 * they read the same returns, and only the first one's flush is written.
 */
#[CoversClass(DoctrineReturnRepository::class)]
#[CoversClass(ReturnOrderLock::class)]
#[CoversClass(Returns::class)]
final class DoctrineReturnRepositoryTest extends TestCase
{
    private string $path;

    private EntityManager $entityManager;

    private InMemoryOrders $orders;

    private DateTimeImmutable $at;

    #[Override]
    protected function setUp(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'phil-returns-');
        self::assertIsString($path);
        $this->path = $path;
        $this->entityManager = $this->newEntityManager();
        new SchemaTool($this->entityManager)->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());
        $this->orders = new InMemoryOrders();
        $this->at = new DateTimeImmutable('2026-11-03 10:00:00');
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->entityManager->getConnection()->close();
        unlink($this->path);
    }

    public function testTheFirstTwoRequestsOfAnOrderAtOnceAreNotBothWritten(): void
    {
        $order = $this->order();
        $other = $this->newEntityManager();
        $this->returns($this->entityManager)->request($order, $this->tea(2), $this->at);
        $this->returns($other)->request($order, $this->tea(2), $this->at);
        $this->entityManager->flush();

        try {
            $other->flush();
            self::fail('Two first requests of one order were both written.');
        } catch (UniqueConstraintViolationException) {
            $other->getConnection()->close();
        }

        $this->assertTheRetryIsRefused($order, '2 of product:TEA cannot come back: 1 can.', 2);
        self::assertSame([['A-1', 1]], $this->entityManager->getConnection()->fetchAllNumeric('SELECT order_number, requests FROM phil_commerce_return_order_lock'));
    }

    public function testTwoLaterRequestsOfAnOrderAtOnceAreNotBothWritten(): void
    {
        $order = $this->order();
        $this->returns($this->entityManager)->request($order, $this->tea(1), $this->at);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $other = $this->newEntityManager();
        $this->returns($this->entityManager)->request($order, $this->tea(2), $this->at);
        $this->returns($other)->request($order, $this->tea(2), $this->at);
        $this->entityManager->flush();

        try {
            $other->flush();
            self::fail('Two requests made over the same lock of an order were both written.');
        } catch (OptimisticLockException) {
            $other->getConnection()->close();
        }

        $this->assertTheRetryIsRefused($order, '2 of product:TEA cannot come back: 0 can.', 3);
        self::assertSame([['A-1', 2, 2]], $this->entityManager->getConnection()->fetchAllNumeric('SELECT order_number, requests, version FROM phil_commerce_return_order_lock'));
        self::assertSame(2, $this->entityManager->find(ReturnOrderLock::class, 'A-1')?->requests());
    }

    public function testEachOrderHasItsOwnLock(): void
    {
        $first = $this->order('A-1');
        $later = $this->returns($this->entityManager)->request($first, $this->tea(1), $this->at->modify('+1 day'));
        $this->returns($this->entityManager)->request($this->order('A-2'), $this->tea(3), $this->at);
        $this->entityManager->flush();
        $earlier = $this->returns($this->entityManager)->request($first, $this->tea(2), $this->at);
        $this->entityManager->flush();
        $this->entityManager->clear();

        // The returns of one order only, the earliest requested first, whatever the order they were written in.
        self::assertSame([$earlier->id, $later->id], array_map(static fn (ReturnRequest $return): string => $return->id, new DoctrineReturnRepository($this->entityManager)->returnsOf('A-1')));

        self::assertSame([['A-1', 2, 2], ['A-2', 1, 1]], $this->entityManager->getConnection()->fetchAllNumeric('SELECT order_number, requests, version FROM phil_commerce_return_order_lock ORDER BY order_number'));
    }

    /**
     * The request refused at its flush, retried in a new entity manager, finds the first one's return and is refused;
     * the returns of the order hold the units written, never more than the order has.
     */
    private function assertTheRetryIsRefused(Order $order, string $message, int $held): void
    {
        $retry = $this->newEntityManager();

        try {
            $this->returns($retry)->request($order, $this->tea(2), $this->at);
            self::fail('A retried request took back units another return holds.');
        } catch (ReturnRefused $returnRefused) {
            self::assertSame($message, $returnRefused->getMessage());
        } finally {
            $retry->getConnection()->close();
        }

        $this->entityManager->clear();
        self::assertSame($held, array_sum(array_map(static fn (ReturnRequest $return): int => $return->quantityOf('product:TEA'), new DoctrineReturnRepository($this->entityManager)->returnsOf('A-1'))));
    }

    private function returns(EntityManager $entityManager): Returns
    {
        return new Returns($this->orders, new DoctrineReturnRepository($entityManager), new Payments([new ReturnsGateway()], new InMemoryPayments()));
    }

    /**
     * @return list<array{line: string, quantity: int, reason: ReturnReason}>
     */
    private function tea(int $quantity): array
    {
        return [['line' => 'product:TEA', 'quantity' => $quantity, 'reason' => ReturnReason::Other]];
    }

    /**
     * Three teas at 5.00, placed.
     */
    private function order(string $number = 'A-1'): Order
    {
        $cad = Currency::of('CAD');
        $order = Order::open($number, $cad);
        $order->add(Sellable::of(SellableReference::of('product', 'TEA'), 'Tea', Money::of(500, $cad), 'standard'), 3, Money::of(500, $cad));
        $order->place($this->at);

        $this->orders->add($order);

        return $order;
    }

    /**
     * A unit of work of its own, on a connection of its own: another request.
     */
    private function newEntityManager(): EntityManager
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        return new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $this->path]), $configuration);
    }
}
