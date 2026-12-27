<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Memory;

use DateTimeImmutable;
use Phil\ActivitypubBundle\Domain\Contract\SeenSignatureStore;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The signatures already received, kept in memory for tests: another process does not know them, so a request can be
 * replayed to it.
 */
final class InMemorySeenSignatureStore implements SeenSignatureStore, ResetInterface
{
    /** @var array<string, DateTimeImmutable> */
    private array $until = [];

    public function remember(string $signature, DateTimeImmutable $until, DateTimeImmutable $now): bool
    {
        $this->until = array_filter($this->until, static fn (DateTimeImmutable $end): bool => $end >= $now);

        if (isset($this->until[$signature])) {
            return false;
        }

        $this->until[$signature] = $until;

        return true;
    }

    public function reset(): void
    {
        $this->until = [];
    }
}
