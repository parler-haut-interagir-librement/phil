<?php

declare(strict_types=1);

namespace Phil\CommerceConsignmentBundle\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceConsignmentBundle\Application\ConsignmentStock;
use Phil\CommerceConsignmentBundle\Domain\ValueObject\OwnerQuantity;
use Phil\CommerceConsignmentBundle\Infrastructure\Returns\ReturnsRestocking;
use Phil\CommerceConsignmentBundle\PhilCommerceConsignmentBundle;
use Phil\CommerceConsignmentBundle\Tests\Functional\App\TestKernel;
use Phil\CommerceConsignmentBundle\Tests\Unit\Support\Fixtures;
use Phil\CommerceLogisticsBundle\Application\Stock;
use Phil\CommerceLogisticsBundle\Domain\Model\Location;
use Phil\CommerceLogisticsBundle\Domain\Model\StockMovement;
use Phil\CommerceLogisticsBundle\Domain\Repository\LocationRepository;
use Phil\CommerceLogisticsBundle\Domain\Repository\StockRepository;
use Phil\CommerceLogisticsBundle\Domain\Stock\MovementKind;
use Phil\CommerceReturnsBundle\Application\Returns;
use Phil\CommerceReturnsBundle\Domain\Rma\ItemCondition;
use Phil\CommerceReturnsBundle\Domain\Rma\ReturnReason;
use Phil\Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * A shipped order returned through `phil/commerce-returns-bundle`: the resellable copies go back to the owners they
 * were sold from, and on the shelf once, through the container.
 */
#[CoversClass(PhilCommerceConsignmentBundle::class)]
#[CoversClass(ReturnsRestocking::class)]
#[CoversClass(ConsignmentStock::class)]
final class ReturnsRestockingFlowTest extends KernelTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        // Symfony registers the event dispatcher only when a package of production requires it: installed alone, the
        // bundle has it for development only, and no kernel can boot.
        if (!ContainerBuilder::willBeAvailable('symfony/event-dispatcher', EventDispatcher::class, ['symfony/dependency-injection'])) {
            self::markTestSkipped('The event dispatcher is installed for development only: no kernel can boot.');
        }

        self::bootKernel();
        $entityManager = $this->entityManager();
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
        $this->service(LocationRepository::class)->addLocation(Location::of(Fixtures::SHELF, 'Store', 10));
        $entityManager->flush();
    }

    public function testAReturnedCopyGoesBackToItsConsignorAndOnTheShelfOnce(): void
    {
        $this->service(ConsignmentStock::class)->receive(Fixtures::mixedReceipt(), Fixtures::at(9));
        $this->entityManager()->flush();
        $order = Order::open('2026-0001', Currency::of('CAD'));
        $order->add(Sellable::of(SellableReference::of('product', Fixtures::BOOK), 'Book', Fixtures::cad(2000), 'goods'), 6, Fixtures::cad(2000));
        $order->place(Fixtures::at(10));
        $this->service(OrderRepository::class)->add($order);
        $this->service(Stock::class)->reserve($order, Fixtures::at(10));
        $this->entityManager()->flush();
        $this->service(Stock::class)->ship('2026-0001', Fixtures::at(11));
        $this->entityManager()->flush();

        $returns = $this->service(Returns::class);
        $return = $returns->request($order, [['line' => 'product:'.Fixtures::BOOK, 'quantity' => 2, 'reason' => ReturnReason::ChangedMind]], Fixtures::at(12));
        $returns->authorize($return->id, Fixtures::at(12));
        $returns->receive($return->id, ['product:'.Fixtures::BOOK => ItemCondition::Resellable], Fixtures::at(13));
        $this->entityManager()->flush();
        $this->entityManager()->clear();

        // Sold consigned first, the shop's copy last: it comes back first, then one of the author's.
        self::assertSame([['', 5], [Fixtures::AUTHOR, 1]], array_map(static fn (OwnerQuantity $split): array => [$split->owner->key(), $split->quantity], $this->service(ConsignmentStock::class)->split(Fixtures::BOOK)));
        $stock = $this->service(StockRepository::class);
        self::assertSame(6, $stock->level(Fixtures::BOOK, Fixtures::SHELF)?->onHand());
        self::assertSame([MovementKind::Returned], array_values(array_filter(
            array_map(static fn (StockMovement $movement): MovementKind => $movement->kind, $stock->journal(Fixtures::BOOK, Fixtures::SHELF)),
            static fn (MovementKind $kind): bool => MovementKind::Returned === $kind,
        )));
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = self::getContainer()->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }
}
