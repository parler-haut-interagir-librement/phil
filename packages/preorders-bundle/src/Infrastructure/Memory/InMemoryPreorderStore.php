<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Infrastructure\Memory;

use DateTimeImmutable;
use Override;
use Phil\PreordersBundle\Domain\Contract\PreorderStore;
use Phil\PreordersBundle\Domain\Preorder;
use Phil\PreordersBundle\Domain\PreorderState;
use Phil\PreordersBundle\Domain\Release;

/**
 * Releases and pre-orders kept in memory, for tests and demonstrations. Emptied between requests by `kernel.reset`.
 */
final class InMemoryPreorderStore implements PreorderStore
{
    /** @var array<string, Release> */
    private array $releases = [];

    /** @var array<string, Preorder> */
    private array $preorders = [];

    #[Override]
    public function findRelease(string $key): ?Release
    {
        return $this->releases[$key] ?? null;
    }

    #[Override]
    public function saveRelease(Release $release): void
    {
        $this->releases[$release->key] = $release;
    }

    #[Override]
    public function findPreorder(string $orderNumber): ?Preorder
    {
        return $this->preorders[$orderNumber] ?? null;
    }

    #[Override]
    public function savePreorder(Preorder $preorder): void
    {
        $this->preorders[$preorder->orderNumber] = $preorder;
    }

    #[Override]
    public function openPreorders(string $releaseKey, int $limit): array
    {
        return $this->open($releaseKey, $limit, static fn (): bool => true);
    }

    #[Override]
    public function remindablePreorders(string $releaseKey, DateTimeImmutable $remindedBy, int $limit): array
    {
        return $this->open($releaseKey, $limit, static fn (Preorder $preorder): bool => !$preorder->remindersStopped() && ($preorder->remindedAt() ?? $preorder->placedAt) <= $remindedBy);
    }

    #[Override]
    public function unnoticedPreorders(string $releaseKey, DateTimeImmutable $requestedBy, int $limit): array
    {
        return $this->open($releaseKey, $limit, static fn (Preorder $preorder): bool => $preorder->awaitsNotice() && ($preorder->noticeRequestedAt() ?? $requestedBy) <= $requestedBy);
    }

    #[Override]
    public function noticedPreorders(string $releaseKey, DateTimeImmutable $noticedBy, int $limit): array
    {
        return $this->open($releaseKey, $limit, static fn (Preorder $preorder): bool => $preorder->noticedAt() instanceof DateTimeImmutable && $preorder->noticedAt() <= $noticedBy);
    }

    #[Override]
    public function unconfirmedCancellations(string $releaseKey, DateTimeImmutable $dueBy, int $limit): array
    {
        return $this->due($releaseKey, $dueBy, $limit, static fn (Preorder $preorder): ?DateTimeImmutable => $preorder->cancellationDueAt());
    }

    #[Override]
    public function unconfirmedBillings(string $releaseKey, DateTimeImmutable $dueBy, int $limit): array
    {
        return $this->due($releaseKey, $dueBy, $limit, static fn (Preorder $preorder): ?DateTimeImmutable => $preorder->billingDueAt());
    }

    public function reset(): void
    {
        $this->releases = [];
        $this->preorders = [];
    }

    /**
     * @param callable(Preorder): ?DateTimeImmutable $dueAt
     *
     * @return list<string>
     */
    private function due(string $releaseKey, DateTimeImmutable $dueBy, int $limit, callable $dueAt): array
    {
        $due = array_filter($this->preorders, static fn (Preorder $preorder): bool => $preorder->releaseKey === $releaseKey && $dueAt($preorder) instanceof DateTimeImmutable && $dueAt($preorder) <= $dueBy);
        usort($due, static fn (Preorder $a, Preorder $b): int => [$dueAt($a), $a->orderNumber] <=> [$dueAt($b), $b->orderNumber]);

        return \array_slice(array_map(static fn (Preorder $preorder): string => $preorder->orderNumber, $due), 0, $limit);
    }

    /**
     * @param callable(Preorder): bool $kept
     *
     * @return list<string>
     */
    private function open(string $releaseKey, int $limit, callable $kept): array
    {
        $open = array_filter($this->preorders, static fn (Preorder $preorder): bool => $preorder->releaseKey === $releaseKey && PreorderState::Open === $preorder->state() && $kept($preorder));
        usort($open, static fn (Preorder $a, Preorder $b): int => [$a->placedAt, $a->orderNumber] <=> [$b->placedAt, $b->orderNumber]);

        return \array_slice(array_map(static fn (Preorder $preorder): string => $preorder->orderNumber, $open), 0, $limit);
    }
}
