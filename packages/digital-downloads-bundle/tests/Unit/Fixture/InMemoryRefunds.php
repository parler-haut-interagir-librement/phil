<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Tests\Unit\Fixture;

use LogicException;
use Override;
use Phil\CommerceBundle\Domain\Contract\RefundRepository;
use Phil\CommerceBundle\Domain\Model\Refund;

final class InMemoryRefunds implements RefundRepository
{
    /** @var list<Refund> */
    private array $refunds = [];

    #[Override]
    public function findRefund(string $id): ?Refund
    {
        throw new LogicException('The bridge reads the refunds of a payment only.');
    }

    #[Override]
    public function refundsOf(string $paymentId): array
    {
        return array_values(array_filter($this->refunds, static fn (Refund $refund): bool => $refund->paymentId === $paymentId));
    }

    #[Override]
    public function addRefund(Refund $refund): void
    {
        $this->refunds[] = $refund;
    }
}
