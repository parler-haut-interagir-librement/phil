<?php

declare(strict_types=1);

namespace Phil\CommerceConsignmentBundle\Tests\Unit\Support;

use DateTimeImmutable;
use LogicException;
use Override;
use Phil\CommerceReturnsBundle\Domain\Model\ReturnCreditNote;
use Phil\CommerceReturnsBundle\Domain\Model\ReturnRequest;
use Phil\CommerceReturnsBundle\Domain\Repository\ReturnRepository;

/**
 * The returns of `phil/commerce-returns-bundle` the restocking reads: found by identifier, nothing else.
 */
final class ReturnsMemory implements ReturnRepository
{
    /** @var array<string, ReturnRequest> */
    private array $returns = [];

    #[Override]
    public function findReturn(string $id): ?ReturnRequest
    {
        return $this->returns[$id] ?? null;
    }

    #[Override]
    public function addReturn(ReturnRequest $return): void
    {
        $this->returns[$return->id] = $return;
    }

    #[Override]
    public function lockOrder(string $orderNumber): void
    {
        throw new LogicException('Not read by the restocking.');
    }

    #[Override]
    public function returnsOf(string $orderNumber): array
    {
        throw new LogicException('Not read by the restocking.');
    }

    #[Override]
    public function authorizedBefore(DateTimeImmutable $before): array
    {
        throw new LogicException('Not read by the restocking.');
    }

    #[Override]
    public function findCreditNote(string $returnId): ?ReturnCreditNote
    {
        throw new LogicException('Not read by the restocking.');
    }

    #[Override]
    public function addCreditNote(ReturnCreditNote $note): void
    {
        throw new LogicException('Not read by the restocking.');
    }
}
