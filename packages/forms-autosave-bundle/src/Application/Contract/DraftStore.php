<?php

declare(strict_types=1);

namespace Phil\FormsAutosaveBundle\Application\Contract;

use DateTimeImmutable;
use Phil\FormsAutosaveBundle\Domain\Model\Draft;
use Phil\FormsAutosaveBundle\Domain\ValueObject\DraftKey;

/**
 * Where the drafts of the server are kept, each under its owner's hash and its key, written by compare-and-set: an
 * insertion fails when the draft exists, a replacement when another revision was saved meanwhile, and a removal leaves
 * a draft saved meanwhile in place.
 */
interface DraftStore
{
    public function find(string $owner, DraftKey $key): ?Draft;

    /**
     * Keeps a first revision; false when the owner already has a draft under that key.
     */
    public function insert(Draft $draft): bool;

    /**
     * Puts the next revision in place of the one read; false when the stored revision is no longer the one read.
     */
    public function replace(Draft $read, Draft $next): bool;

    /**
     * Deletes the draft read only while the stored one is still that draft, with the same revision and the same expiry:
     * a draft saved meanwhile, even a first revision saved again after an expired one, stays.
     */
    public function remove(Draft $read): void;

    public function delete(string $owner, DraftKey $key): void;

    /**
     * Every draft kept under an owner's hash, by key, those expired that the purge has not deleted yet included.
     *
     * @return list<Draft>
     */
    public function ofOwner(string $owner): array;

    /**
     * Deletes every draft kept under an owner's hash, and tells how many.
     */
    public function deleteOwner(string $owner): int;

    /**
     * Deletes the drafts expired at a moment, and tells how many.
     */
    public function purge(DateTimeImmutable $now): int;
}
