<?php

declare(strict_types=1);

namespace Phil\IdentityProviderGoogleBundle\Infrastructure\Cache;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use Override;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * A cache item handed to a computation, which passes everything on to the item and notes the expiry the computation
 * gives it: what `StaleSigningKeys` reads the end of the freshness of a set of keys from.
 *
 * @internal
 */
final class ObservedLifetime implements ItemInterface
{
    /** The Unix time the item expires at, or null without an expiry. */
    public private(set) ?int $expiry = null;

    public function __construct(
        private readonly ItemInterface $item,
        private readonly DateTimeImmutable $now,
    ) {
    }

    #[Override]
    public function getKey(): string
    {
        return $this->item->getKey();
    }

    #[Override]
    public function get(): mixed
    {
        return $this->item->get();
    }

    #[Override]
    public function isHit(): bool
    {
        return $this->item->isHit();
    }

    #[Override]
    public function set(mixed $value): static
    {
        $this->item->set($value);

        return $this;
    }

    #[Override]
    public function expiresAt(?DateTimeInterface $expiration): static
    {
        $this->item->expiresAt($expiration);
        $this->expiry = $expiration?->getTimestamp();

        return $this;
    }

    #[Override]
    public function expiresAfter(int|DateInterval|null $time): static
    {
        $this->item->expiresAfter($time);
        $this->expiry = match (true) {
            null === $time => null,
            $time instanceof DateInterval => $this->now->add($time)->getTimestamp(),
            default => $this->now->getTimestamp() + $time,
        };

        return $this;
    }

    #[Override]
    public function tag(iterable|string $tags): static
    {
        $this->item->tag($tags);

        return $this;
    }

    /**
     * @return array<mixed>
     */
    #[Override]
    public function getMetadata(): array
    {
        return $this->item->getMetadata();
    }
}
