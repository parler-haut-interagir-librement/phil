<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads\Memory;

use DateTimeImmutable;
use Override;
use Phil\DigitalDownloads\Contract\EntitlementStore;
use Phil\DigitalDownloads\Entitlement;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Rights and pages held in memory, for tests; emptied by `reset()` between the requests of a worker.
 */
final class InMemoryEntitlementStore implements EntitlementStore, ResetInterface
{
    /** @var array<string, Entitlement> by identifier, in the order they were granted */
    private array $entitlements = [];

    /** @var array<string, string> the hash of each address's page, by address */
    private array $pages = [];

    #[Override]
    public function add(Entitlement $entitlement): Entitlement
    {
        $granted = array_find($this->entitlements, static fn (Entitlement $kept): bool => $kept->order === $entitlement->order && $kept->product === $entitlement->product);

        return $granted ?? $this->entitlements[$entitlement->id] = $entitlement;
    }

    #[Override]
    public function find(string $id): ?Entitlement
    {
        return $this->entitlements[$id] ?? null;
    }

    #[Override]
    public function forEmail(string $email): array
    {
        $found = array_filter($this->entitlements, static fn (Entitlement $entitlement): bool => $email === $entitlement->email);
        usort($found, static fn (Entitlement $a, Entitlement $b): int => [$b->grantedAt, $a->id] <=> [$a->grantedAt, $b->id]);

        return $found;
    }

    #[Override]
    public function forOrder(string $order): array
    {
        $found = array_filter($this->entitlements, static fn (Entitlement $entitlement): bool => $order === $entitlement->order);
        usort($found, static fn (Entitlement $a, Entitlement $b): int => [$a->grantedAt, $a->id] <=> [$b->grantedAt, $b->id]);

        return $found;
    }

    #[Override]
    public function owners(string $product): array
    {
        $owners = [];

        foreach ($this->entitlements as $entitlement) {
            if ($product === $entitlement->product && !$entitlement->isRevoked()) {
                $owners[$entitlement->email] = $entitlement->email;
            }
        }

        return array_values($owners);
    }

    #[Override]
    public function revoke(string $id, DateTimeImmutable $at): void
    {
        $kept = $this->entitlements[$id] ?? null;

        if ($kept instanceof Entitlement && !$kept->isRevoked()) {
            $this->entitlements[$id] = new Entitlement($kept->id, $kept->email, $kept->order, $kept->product, $kept->files, $kept->buyer, $kept->grantedAt, $at);
        }
    }

    #[Override]
    public function restore(string $id): void
    {
        $kept = $this->entitlements[$id] ?? null;

        if ($kept instanceof Entitlement) {
            $this->entitlements[$id] = new Entitlement($kept->id, $kept->email, $kept->order, $kept->product, $kept->files, $kept->buyer, $kept->grantedAt);
        }
    }

    #[Override]
    public function savePage(string $email, string $hash, DateTimeImmutable $at): void
    {
        $this->pages[$email] = $hash;
    }

    #[Override]
    public function pageOwner(string $hash): ?string
    {
        $owner = array_search($hash, $this->pages, true);

        return false === $owner ? null : $owner;
    }

    #[Override]
    public function reset(): void
    {
        $this->entitlements = [];
        $this->pages = [];
    }
}
