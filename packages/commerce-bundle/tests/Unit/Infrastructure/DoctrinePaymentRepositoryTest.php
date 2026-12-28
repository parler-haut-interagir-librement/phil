<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\UnitOfWork;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceBundle\Infrastructure\Doctrine\DoctrinePaymentRepository;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DoctrinePaymentRepository::class)]
final class DoctrinePaymentRepositoryTest extends TestCase
{
    /**
     * The payments that wait for their flush are among the order's, the oldest first, two of one instant by their
     * identifier; those of another order and the other entities are left out.
     */
    public function testTheOrdersPaymentsAreThoseStoredAndThoseAdded(): void
    {
        $order = $this->order('A-1');
        $stored = $this->payment($order, '10:20');
        $last = $this->payment($order, '10:30');
        $first = $this->payment($order, '10:10');
        $second = $this->payment($order, '10:10');
        $found = $this->createMock(EntityRepository::class);
        $found->expects($this->once())->method('findBy')->with(['orderNumber' => 'A-1'])->willReturn([$last, $stored]);

        $unitOfWork = self::createStub(UnitOfWork::class);
        $unitOfWork->method('getScheduledEntityInsertions')->willReturn([
            11 => $order,
            12 => $second,
            13 => $this->payment($this->order('a-1'), '10:00'),
            14 => $first,
        ]);

        $entityManager = self::createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($found);
        $entityManager->method('getUnitOfWork')->willReturn($unitOfWork);

        self::assertSame([$first, $second, $stored, $last], new DoctrinePaymentRepository($entityManager)->forOrder('A-1'));
    }

    public function testAPaymentIsFoundAndAddedThroughTheEntityManager(): void
    {
        $payment = $this->payment($this->order('A-1'), '10:00');
        $found = $this->createMock(EntityRepository::class);
        $found->expects($this->once())->method('findOneBy')->with(['method' => 'card', 'externalReference' => 'pi_1'])->willReturn($payment);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($found);
        $entityManager->expects($this->once())->method('find')->with(Payment::class, $payment->id)->willReturn($payment);
        $entityManager->expects($this->once())->method('persist')->with($payment);

        $repository = new DoctrinePaymentRepository($entityManager);
        $repository->add($payment);

        self::assertSame($payment, $repository->find($payment->id));
        self::assertSame($payment, $repository->findByExternalReference('card', 'pi_1'));
    }

    private function payment(Order $order, string $time): Payment
    {
        return Payment::create($order, 'card', Money::of(100, Currency::of('CAD')), new DateTimeImmutable('2026-11-11 '.$time.':00 UTC'));
    }

    private function order(string $number): Order
    {
        $price = Money::of(1_000, Currency::of('CAD'));
        $order = Order::open($number, Currency::of('CAD'));
        $order->add(Sellable::of(SellableReference::of('product', 'A'), 'A', $price, 'standard'), 1, $price);
        $order->place(new DateTimeImmutable('2026-11-11 09:00:00 UTC'));

        return $order;
    }
}
