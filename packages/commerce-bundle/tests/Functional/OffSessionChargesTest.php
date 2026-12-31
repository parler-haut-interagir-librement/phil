<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Functional;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Phil\CommerceBundle\Application\Payments;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Payment\PaymentState;
use Phil\CommerceBundle\Domain\ValueObject\SavedPaymentMethod;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceBundle\Infrastructure\Doctrine\OffSessionCharges;
use Phil\CommerceBundle\Tests\Unit\Support\LedgerGateway;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A charge without the buyer through the container; its failures are in the unit test of `OffSessionCharges`.
 */
#[CoversClass(OffSessionCharges::class)]
#[CoversClass(Payments::class)]
#[CoversClass(Payment::class)]
final class OffSessionChargesTest extends FunctionalTestCase
{
    private const string AT = '2026-12-29T10:00:00Z';

    private LedgerGateway $processor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchema($this->entityManager());
        $this->processor = $this->service(LedgerGateway::class, LedgerGateway::class);
        $this->processor->ledger = (string) tempnam(sys_get_temp_dir(), 'ledger');

        $order = Order::open('2026-0001', Currency::of('CAD'));
        $order->add(Sellable::of(SellableReference::of('product', 'dice'), 'Dice', $this->cad(1_000), 'goods'), 1, $this->cad(1_000));
        $order->place(new DateTimeImmutable(self::AT));
        $this->entityManager()->persist($order);
        $this->entityManager()->flush();
        $this->entityManager()->clear();
    }

    protected function tearDown(): void
    {
        // No processor when the parent skipped the test before the kernel booted.
        if (isset($this->processor)) {
            @unlink($this->processor->ledger);
        }

        parent::tearDown();
    }

    public function testAChargeIsStoredThenAskedAndForgetsTheSavedMethod(): void
    {
        $payment = $this->charge(amount: 400);

        self::assertSame(PaymentState::Processing, $payment->state());
        self::assertSame([$payment->id], $this->processor->debits());
        self::assertSame(
            [['state' => 'processing', 'charge_key' => 'balance', 'external_reference' => 'dd_'.$payment->id, 'saved_customer' => null, 'saved_method' => null]],
            $this->stored(),
        );
        self::assertSame([], $this->charges()->awaiting());
    }

    private function charge(string $key = 'balance', ?int $amount = null, string $at = self::AT): Payment
    {
        return $this->charges()->charge('2026-0001', $this->saved(), $key, new DateTimeImmutable($at), null === $amount ? null : $this->cad($amount));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function stored(): array
    {
        return $this->entityManager()->getConnection()->fetchAllAssociative('SELECT state, charge_key, external_reference, saved_customer, saved_method FROM phil_commerce_payment ORDER BY id');
    }

    private function charges(): OffSessionCharges
    {
        return $this->service(OffSessionCharges::class, OffSessionCharges::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        return $this->service('doctrine.orm.entity_manager', EntityManagerInterface::class);
    }

    private function saved(): SavedPaymentMethod
    {
        return SavedPaymentMethod::of('sepa_debit', 'cus_1', 'pm_1');
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }
}
