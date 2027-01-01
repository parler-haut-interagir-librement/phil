<?php

declare(strict_types=1);

namespace Phil\AccessBundle\Application\Contract;

use Phil\Resource\ResourceReference;

/**
 * Deletes what a subject was given in every partition, the default one included, whichever the current unit of work
 * acts in: what the erasure of a person who belongs to several tenants needs.
 */
interface SubjectErasure
{
    /**
     * Deletes the tuples given to `$subject`, itself or a set of it, on objects of `$kinds`; the others stay. All
     * or nothing: when it throws, nothing was deleted, and calling it again finishes the work.
     *
     * @param non-empty-list<string> $kinds the kinds of the objects
     *
     * @return int how many tuples were deleted
     */
    public function forget(ResourceReference $subject, array $kinds): int;
}
