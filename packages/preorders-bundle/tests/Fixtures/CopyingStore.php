<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Tests\Fixtures;

use DateTimeImmutable;
use Override;
use Phil\PreordersBundle\Domain\Contract\PreorderStore;
use Phil\PreordersBundle\Domain\Preorder;
use Phil\PreordersBundle\Domain\Release;
use Phil\PreordersBundle\Infrastructure\Memory\InMemoryPreorderStore;

/**
 * A store that keeps copies, as a database does: what is changed and not saved is not kept.
 */
final class CopyingStore implements PreorderStore
{
    private InMemoryPreorderStore $kept;

    public function __construct()
    {
        $this->kept = new InMemoryPreorderStore();
    }

    #[Override]
    public function findRelease(string $key): ?Release
    {
        $release = $this->kept->findRelease($key);

        return $release instanceof Release ? clone $release : null;
    }

    #[Override]
    public function saveRelease(Release $release): void
    {
        $this->kept->saveRelease(clone $release);
    }

    #[Override]
    public function findPreorder(string $orderNumber): ?Preorder
    {
        $preorder = $this->kept->findPreorder($orderNumber);

        return $preorder instanceof Preorder ? clone $preorder : null;
    }

    #[Override]
    public function savePreorder(Preorder $preorder): void
    {
        $this->kept->savePreorder(clone $preorder);
    }

    #[Override]
    public function openPreorders(string $releaseKey, int $limit): array
    {
        return $this->kept->openPreorders($releaseKey, $limit);
    }

    #[Override]
    public function remindablePreorders(string $releaseKey, DateTimeImmutable $remindedBy, int $limit): array
    {
        return $this->kept->remindablePreorders($releaseKey, $remindedBy, $limit);
    }

    #[Override]
    public function unnoticedPreorders(string $releaseKey, DateTimeImmutable $requestedBy, int $limit): array
    {
        return $this->kept->unnoticedPreorders($releaseKey, $requestedBy, $limit);
    }

    #[Override]
    public function noticedPreorders(string $releaseKey, DateTimeImmutable $noticedBy, int $limit): array
    {
        return $this->kept->noticedPreorders($releaseKey, $noticedBy, $limit);
    }

    #[Override]
    public function unconfirmedCancellations(string $releaseKey, DateTimeImmutable $dueBy, int $limit): array
    {
        return $this->kept->unconfirmedCancellations($releaseKey, $dueBy, $limit);
    }

    #[Override]
    public function unconfirmedBillings(string $releaseKey, DateTimeImmutable $dueBy, int $limit): array
    {
        return $this->kept->unconfirmedBillings($releaseKey, $dueBy, $limit);
    }
}
