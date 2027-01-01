<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use Override;
use Phil\NewsletterBundle\Domain\Contract\DeliveryRepository;
use Phil\NewsletterBundle\Domain\Model\Delivery;

/**
 * Deliveries whose every claim is lost to a rival worker, which claims the delivery just before; the rest goes to
 * another repository.
 */
final readonly class RivalClaims implements DeliveryRepository
{
    public function __construct(
        private DeliveryRepository $inner,
    ) {
    }

    #[Override]
    public function create(Delivery $delivery): bool
    {
        return $this->inner->create($delivery);
    }

    #[Override]
    public function save(Delivery $delivery): void
    {
        $this->inner->save($delivery);
    }

    #[Override]
    public function claim(string $id, DateTimeImmutable $now): bool
    {
        $this->inner->claim($id, $now);

        return $this->inner->claim($id, $now);
    }

    #[Override]
    public function interrupt(DateTimeImmutable $claimedBefore, DateTimeImmutable $createdBefore, int $limit): array
    {
        return $this->inner->interrupt($claimedBefore, $createdBefore, $limit);
    }

    #[Override]
    public function requeueInterrupted(string $runId): int
    {
        return $this->inner->requeueInterrupted($runId);
    }

    #[Override]
    public function get(string $id): ?Delivery
    {
        return $this->inner->get($id);
    }

    #[Override]
    public function ofSubscriber(string $subscriberId): array
    {
        return $this->inner->ofSubscriber($subscriberId);
    }

    #[Override]
    public function countByStatus(string $campaignId): array
    {
        return $this->inner->countByStatus($campaignId);
    }

    #[Override]
    public function countOfRun(string $runId): int
    {
        return $this->inner->countOfRun($runId);
    }

    #[Override]
    public function pendingOfRun(string $runId, ?string $after, int $limit): array
    {
        return $this->inner->pendingOfRun($runId, $after, $limit);
    }

    #[Override]
    public function skipPendingOfRun(string $runId): int
    {
        return $this->inner->skipPendingOfRun($runId);
    }

    #[Override]
    public function removeOfSubscriber(string $subscriberId): int
    {
        return $this->inner->removeOfSubscriber($subscriberId);
    }

    #[Override]
    public function purge(DateTimeImmutable $before, int $limit): int
    {
        return $this->inner->purge($before, $limit);
    }
}
