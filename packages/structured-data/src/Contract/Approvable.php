<?php

declare(strict_types=1);

namespace Phil\StructuredData\Contract;

/**
 * A record or a revision that is approved for readers, or not yet: a draft, a revision awaiting review, a withdrawn
 * one.
 */
interface Approvable
{
    public function isApproved(): bool;
}
