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

    /**
     * What is still to do, whoever tries it next: a deletion that failed at least once, or last tried before `$before`.
     * One noted since and never tried is under way, and is not counted.
     *
     * @return array{int, DateTimeImmutable|null} how many, and when the oldest was asked
     */
    public function left(DateTimeImmutable $before): array;
}
