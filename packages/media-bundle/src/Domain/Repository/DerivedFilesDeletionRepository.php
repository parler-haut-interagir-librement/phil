<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Domain\Repository;

use DateTimeImmutable;
use Phil\MediaBundle\Domain\Model\DerivedFilesDeletion;

/**
 * The deletions of derived files still owed, by medium.
 */
interface DerivedFilesDeletionRepository
{
    /**
     * Notes that the files derived from the medium are owed a deletion from `$at`; noted again, it starts over.
     */
    public function request(string $mediaId, DateTimeImmutable $at): void;

    /**
     * Notes a failed attempt; a deletion not noted does nothing.
     */
    public function failed(string $mediaId, DateTimeImmutable $at, string $failure): void;

    /**
     * Drops the deletion, done or no longer owed; one not noted does nothing.
     */
    public function done(string $mediaId): void;

    /**
     * @return list<DerivedFilesDeletion> at most `$limit` deletions last tried before `$before`, the least recently
     *                                    tried first
     */
    public function due(DateTimeImmutable $before, int $limit): array;
}
