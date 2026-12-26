<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer;

use DateTimeImmutable;
use Phil\OwnershipTransfer\Contract\OwnershipTransferStoreInterface;

/**
 * The store of the tests and of an application that keeps its transfers for one request only. Transfers are kept in
 * the order they were first saved, which is the order they were offered.
 */
final class InMemoryOwnershipTransferStore implements OwnershipTransferStoreInterface
{
    /** @var array<string, Transfer> */
    private array $transfers = [];

    public function find(string $transfer): ?Transfer
    {
        return $this->transfers[$transfer] ?? null;
    }

    public function save(Transfer $transfer): void
    {
        $this->transfers[$transfer->id] = $transfer;
    }

    public function pendingFor(ResourceRef $resource): ?Transfer
    {
        foreach ($this->transfers as $transfer) {
            if (Status::Pending === $transfer->status && $transfer->resource->equals($resource)) {
                return $transfer;
            }
        }

        return null;
    }

    public function pendingTo(string $member, int $limit): array
    {
        return $this->pending(static fn (Transfer $transfer): bool => $member === $transfer->to, $limit);
    }

    public function pendingFrom(string $member, int $limit): array
    {
        return $this->pending(static fn (Transfer $transfer): bool => $member === $transfer->from, $limit);
    }

    public function waitingTo(string $member, DateTimeImmutable $now, int $limit): array
    {
        return $this->pending(static fn (Transfer $transfer): bool => $member === $transfer->to && $transfer->isPendingAt($now), $limit);
    }

    public function waitingFrom(string $member, DateTimeImmutable $now, int $limit): array
    {
        return $this->pending(static fn (Transfer $transfer): bool => $member === $transfer->from && $transfer->isPendingAt($now), $limit);
    }

    public function pendingExpiredAt(DateTimeImmutable $now, int $limit): array
    {
        $expired = $this->pending(static fn (Transfer $transfer): bool => $transfer->expiresAt <= $now, \PHP_INT_MAX);
        usort($expired, static fn (Transfer $a, Transfer $b): int => $a->expiresAt <=> $b->expiresAt);

        return \array_slice($expired, 0, $limit);
    }

    public function historyOf(ResourceRef $resource, int $limit, int $offset): array
    {
        $history = array_filter($this->transfers, static fn (Transfer $transfer): bool => $transfer->resource->equals($resource));

        return \array_slice(array_values($history), $offset, $limit);
    }

    public function involving(string $member): array
    {
        return array_values(array_filter($this->transfers, static fn (Transfer $transfer): bool => $transfer->involves($member)));
    }

    public function forgetResource(ResourceRef $resource): void
    {
        $this->transfers = array_filter($this->transfers, static fn (Transfer $transfer): bool => !$transfer->resource->equals($resource));
    }

    public function forgetMember(string $member): void
    {
        foreach ($this->transfers as $id => $transfer) {
            $this->transfers[$id] = $transfer->withoutMember($member);
        }
    }

    /**
     * @param callable(Transfer): bool $matches
     *
     * @return list<Transfer>
     */
    private function pending(callable $matches, int $limit): array
    {
        $pending = array_filter($this->transfers, static fn (Transfer $transfer): bool => Status::Pending === $transfer->status && $matches($transfer));

        return \array_slice(array_values($pending), 0, $limit);
    }
}
