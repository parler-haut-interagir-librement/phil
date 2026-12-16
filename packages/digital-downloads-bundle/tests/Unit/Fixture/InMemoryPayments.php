<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Tests\Unit\Fixture;

use LogicException;
use Override;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Repository\PaymentRepository;

final class InMemoryPayments implements PaymentRepository
{
    /** @var list<Payment> */
    private array $payments = [];

    #[Override]
    public function find(string $id): ?Payment
    {
        throw new LogicException('The bridge reads the payments of an order only.');
    }

    #[Override]
    public function findByExternalReference(string $method, string $externalReference): ?Payment
    {
        throw new LogicException('The bridge reads the payments of an order only.');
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
}
