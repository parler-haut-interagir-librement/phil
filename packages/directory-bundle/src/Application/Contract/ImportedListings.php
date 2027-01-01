<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Application\Contract;

use Phil\ContentBundle\Domain\ValueObject\ContentReference;

/**
 * The listings an import created, found by the key each had where it comes from.
 */
interface ImportedListings
{
    public function find(string $key): ?ContentReference;

    /**
     * Lets go of what the import loaded and wrote, so that memory stays bounded however many listings it creates.
     */
    public function release(): void;
}
