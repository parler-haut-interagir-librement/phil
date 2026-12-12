<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads\Memory;

use DateTimeImmutable;
use Override;
use Phil\DigitalDownloads\Claim;
use Phil\DigitalDownloads\Contract\ClaimStore;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Requests for free products held in memory, for tests; emptied by `reset()` between the requests of a worker.
 */
final class InMemoryClaimStore implements ClaimStore, ResetInterface
{
    /** @var array<string, Claim> by address and product */
    private array $claims = [];

    #[Override]
    public function save(Claim $claim): void
    {
        $this->claims[$claim->email."\0".$claim->product] = $claim;
    }

    #[Override]
    public function pending(string $email, string $product): ?Claim
    {
        return $this->claims[$email."\0".$product] ?? null;
    }

    #[Override]
    public function find(string $hash): ?Claim
    {
        return array_find($this->claims, static fn (Claim $claim): bool => $hash === $claim->hash);
    }

    #[Override]
    public function take(string $hash): ?Claim
    {
        $key = array_find_key($this->claims, static fn (Claim $claim): bool => $hash === $claim->hash);

        if (null === $key) {
            return null;
        }

        $claim = $this->claims[$key];
        unset($this->claims[$key]);

        return $claim;
    }

    #[Override]
    public function purge(DateTimeImmutable $before): int
    {
        $kept = array_filter($this->claims, static fn (Claim $claim): bool => $claim->requestedAt >= $before);
        $removed = \count($this->claims) - \count($kept);
        $this->claims = $kept;

        return $removed;
    }

    #[Override]
    public function reset(): void
    {
        $this->claims = [];
    }
}
