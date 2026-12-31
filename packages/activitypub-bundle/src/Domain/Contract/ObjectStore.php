<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\Contract;

use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\PublishedObject;

/**
 * The objects the actors of the site published through the Publisher. It also holds, under their address and never public,
 * the marks CurrentTexts leaves of the texts of other servers a group relayed as corrected or deleted, and of their
 * authors.
 */
interface ObjectStore
{
    public function save(PublishedObject $object): void;

    public function find(Address $id): ?PublishedObject;

    /**
     * How many public objects of the actor are not deleted.
     */
    public function countOf(Address $actor): int;

    /**
     * @param non-negative-int $offset
     * @param positive-int     $limit
     *
     * @return list<PublishedObject> the public ones not deleted, the latest first
     */
    public function page(Address $actor, int $offset, int $limit): array;

    public function removeAll(Address $actor): void;
}
