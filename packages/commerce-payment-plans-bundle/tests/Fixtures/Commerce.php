<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Tests\Fixtures;

use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Application\Port\PaymentGateway;
use Phil\CommerceBundle\Domain\Contract\DeferredSaleRepository;
use Phil\CommerceBundle\Domain\Model\DeferredSale;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Repository\PaymentRepository;
use Phil\CommerceBundle\Domain\ValueObject\PaymentNotification;
use Phil\CommerceBundle\Domain\ValueObject\PaymentStart;
use Phil\Money\Money;
use RuntimeException;

/**
 * The deferred sales, payments and card gateway of the commerce core, kept in memory for the tests.
 */
final class Commerce implements DeferredSaleRepository, PaymentRepository, PaymentGateway
{
    /** @var array<string, DeferredSale> */
    public array $sales = [];

    /** @var list<Payment> */
    public array $payments = [];

    private int $started = 0;

    #[Override]
    public function findDeferredSale(string $orderNumber): ?DeferredSale
    {
        return $this->sales[$orderNumber] ?? null;
    }

    #[Override]
    public function addDeferredSale(DeferredSale $sale): void
    {
        $this->sales[$sale->orderNumber] = $sale;
    }

    #[Override]
    public function dueForBalance(DateTimeImmutable $at, int $limit): array
    {
        return [];
    }

    #[Override]
    public function find(string $id): ?Payment
    {
        return array_find($this->payments, static fn (Payment $payment): bool => $payment->id === $id);
    }

    #[Override]
    public function findByExternalReference(string $method, string $externalReference): ?Payment
    {
        return array_find($this->payments, static fn (Payment $payment): bool => $payment->externalReference() === $externalReference);
    }

    #[Override]
    public function forOrder(string $orderNumber): array
    {
        return array_values(array_filter($this->payments, static fn (Payment $payment): bool => $payment->orderNumber === $orderNumber));
    }

    #[Override]
    public function add(Payment $payment): void
    {
        $this->payments[] = $payment;
    }

    #[Override]
    public function supports(string $method): bool
    {
        return 'card' === $method;
    }

    #[Override]
    public function start(Payment $payment, Order $order): PaymentStart
    {
        return PaymentStart::of('ref-'.++$this->started, 'https://pay.example/'.$payment->id);
    }

    #[Override]
    public function refund(Payment $payment, Money $amount, string $idempotencyKey): void
    {
        throw new RuntimeException('No refund in these tests.');
    }

    #[Override]
    public function read(string $payload, array $headers): PaymentNotification
    {
        throw new RuntimeException('No notification in these tests.');
    }
}
