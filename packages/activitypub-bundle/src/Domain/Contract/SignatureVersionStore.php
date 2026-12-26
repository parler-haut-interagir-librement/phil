<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\Contract;

use Phil\ActivitypubBundle\Domain\SignatureVersion;

/**
 * The generation of signatures each server accepted last.
 */
interface SignatureVersionStore
{
    /**
     * @return ?SignatureVersion null for a server that accepted none yet
     */
    public function find(string $host): ?SignatureVersion;

    public function save(string $host, SignatureVersion $version): void;
}
