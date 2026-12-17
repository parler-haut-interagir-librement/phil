<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Fixtures;

use Doctrine\ORM\EntityManager;
use LogicException;
use Override;
use Phil\MediaBundle\Application\MediaStorage;
use Phil\MediaBundle\Domain\Model\Media;
use Phil\Resource\ResourceReference;
use Phil\TrashBundle\Application\Captured;
use Phil\TrashBundle\Application\TrashHandler;
use Phil\TrashBundle\Domain\Model\TrashItem;

/**
 * The handler of `phil/trash-bundle`'s documentation: the row leaves, the files stay until the purge.
 */
final readonly class MediaTrashHandler implements TrashHandler
{
    public function __construct(private EntityManager $entityManager, private MediaStorage $storage)
    {
    }

    #[Override]
    public function resourceKey(): string
    {
        return 'media';
    }

    #[Override]
    public function supports(object $resource): bool
    {
        return $resource instanceof Media;
    }

    #[Override]
    public function capture(object $resource): Captured
    {
        \assert($resource instanceof Media);

        return new Captured($resource->id, $resource->file()->filename, ['storage_key' => $resource->storageKey()]);
    }

    #[Override]
    public function remove(object $resource): void
    {
        $this->entityManager->remove($resource);
    }

    #[Override]
    public function parentExists(ResourceReference $parent): bool
    {
        return false;
    }

    #[Override]
    public function restore(TrashItem $item, ?ResourceReference $parent): object
    {
        throw new LogicException('Not restored here.');
    }

    #[Override]
    public function purge(TrashItem $item): void
    {
        $this->storage->deletePrefix('originals/'.$item->resource()->id);
        $this->storage->deletePrefix('formats/'.$item->resource()->id);
    }
}
