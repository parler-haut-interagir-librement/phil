<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Fixtures;

use DateTimeImmutable;
use Doctrine\ORM\EntityManager;
use Override;
use Phil\TrashBundle\Domain\Model\TrashItem;
use Phil\TrashBundle\Domain\Repository\TrashItemRepository;

/**
 * A trash kept in memory, which flushes the removal of the handler when an item enters it, as the Doctrine one does.
 */
final class MemoryTrash implements TrashItemRepository
{
    /** @var array<string, TrashItem> */
    private array $items = [];

    public function __construct(private readonly EntityManager $entityManager)
    {
    }

    #[Override]
    public function save(TrashItem $item): void
    {
        $this->items[$item->id] = $item;
        $this->entityManager->flush();
    }

    #[Override]
    public function remove(TrashItem $item): void
    {
        unset($this->items[$item->id]);
    }

    #[Override]
    public function get(string $id): ?TrashItem
    {
        return $this->items[$id] ?? null;
    }

    #[Override]
    public function list(?string $resourceKey = null, int $limit = 50, int $offset = 0): array
    {
        return \array_slice(array_values($this->items), $offset, $limit);
    }

    #[Override]
    public function expired(DateTimeImmutable $now, int $limit): array
    {
        return [];
    }
}
