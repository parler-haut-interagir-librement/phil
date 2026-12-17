<?php

declare(strict_types=1);

namespace Phil\StructuredData\Contract;

/**
 * A record whose content goes through revisions, of which readers see only the one last approved: its structured
 * data is drawn from that revision, never from a newer draft, nor from the record itself.
 */
interface Revisioned
{
    /**
     * The revision readers see, or `null` while none has been approved.
     */
    public function approvedRevision(): ?object;
}
