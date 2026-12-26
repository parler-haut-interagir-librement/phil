<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Memory;

use Phil\ActivitypubBundle\Domain\Contract\ServerFailureStore;
use Phil\ActivitypubBundle\Domain\ValueObject\ServerFailure;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The servers that no longer answer, kept in memory for tests and for trying the bundle out.
 */
final class InMemoryServerFailureStore implements ServerFailureStore, ResetInterface
{
    /** @var array<string, ServerFailure> */
    private array $failures = [];

    public function find(string $host): ?ServerFailure
    {
        return $this->failures[$host] ?? null;
    }

    public function save(string $host, ServerFailure $failure): void
    {
        $this->failures[$host] = $failure;
    }

    public function remove(string $host): void
    {
        unset($this->failures[$host]);
    }

    public function reset(): void
    {
        $this->failures = [];
    }
}
