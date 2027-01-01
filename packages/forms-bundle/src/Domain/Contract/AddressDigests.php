<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Domain\Contract;

use Phil\FormsBundle\Domain\Model\Entry;

/**
 * The digests of addresses the entries are kept with, read one entry at a time and replaced after a change of key.
 */
interface AddressDigests
{
    /**
     * @return iterable<Entry> every entry kept with the digest of an address
     */
    public function entriesWithDigest(): iterable;

    /**
     * Replaces the digest of an entry, unless it changed since the entry was read.
     */
    public function replaceDigest(Entry $entry, string $digest): void;
}
