<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Memory;

use Phil\ActivitypubBundle\Domain\Contract\SignatureVersionStore;
use Phil\ActivitypubBundle\Domain\SignatureVersion;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The generation of signatures each server accepted, kept in memory: every process knocks twice again.
 */
final class InMemorySignatureVersionStore implements SignatureVersionStore, ResetInterface
{
    /** @var array<string, SignatureVersion> */
    private array $versions = [];

    public function find(string $host): ?SignatureVersion
    {
        return $this->versions[$host] ?? null;
    }

    public function save(string $host, SignatureVersion $version): void
    {
        $this->versions[$host] = $version;
    }

    public function reset(): void
    {
        $this->versions = [];
    }
}
