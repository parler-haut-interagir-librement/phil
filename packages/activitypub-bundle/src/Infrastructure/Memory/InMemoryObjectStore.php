<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Memory;

use Phil\ActivitypubBundle\Domain\Contract\ObjectStore;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\PublishedObject;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The objects published, kept in memory for tests and for trying the bundle out.
 */
final class InMemoryObjectStore implements ObjectStore, ResetInterface
{
    /** @var array<string, PublishedObject> */
    private array $objects = [];

    public function save(PublishedObject $object): void
    {
        $this->objects[$object->id->value] = $object;
    }

    public function find(Address $id): ?PublishedObject
    {
        return $this->objects[$id->value] ?? null;
    }

    public function countOf(Address $actor): int
    {
        return \count($this->listed($actor));
    }

    public function page(Address $actor, int $offset, int $limit): array
    {
        $objects = $this->listed($actor);
        usort($objects, static fn (PublishedObject $a, PublishedObject $b): int => [$b->publishedAt, $b->id->value] <=> [$a->publishedAt, $a->id->value]);

        return \array_slice($objects, $offset, $limit);
    }

    public function removeAll(Address $actor): void
    {
        $this->objects = array_filter($this->objects, static fn (PublishedObject $object): bool => !$object->actor->equals($actor));
    }

    public function reset(): void
    {
        $this->objects = [];
    }

    /**
     * @return array<PublishedObject>
     */
    private function listed(Address $actor): array
    {
        return array_filter($this->objects, static fn (PublishedObject $object): bool => $object->public && !$object->isDeleted() && $object->actor->equals($actor));
    }
}
