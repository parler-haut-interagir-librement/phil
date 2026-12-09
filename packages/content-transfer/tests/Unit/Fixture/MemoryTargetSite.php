<?php

declare(strict_types=1);

namespace Phil\ContentTransfer\Tests\Unit\Fixture;

use Override;
use Phil\ContentTransfer\Contract\TargetSiteInterface;
use Phil\ContentTransfer\Incoming;
use Phil\ContentTransfer\Item;

/**
 * A target site in memory: records numbered by kind, found by a natural key — the field `handle` —, at
 * `https://target.example/<kind>/<id>`, except the kinds given no address.
 */
final class MemoryTargetSite implements TargetSiteInterface
{
    /**
     * @var array<string, array<string, Incoming|null>> by kind then identifier; null for a record made by the test
     */
    public array $records = [];

    /**
     * @var list<string> every call that writes, "create kind:id" or "update id"
     */
    public array $calls = [];

    /**
     * @var array<string, string> by "kind:handle"
     */
    private array $handles = [];

    private int $next = 0;

    /**
     * @param list<string> $withoutAddress
     */
    public function __construct(
        private readonly array $withoutAddress = [],
        private readonly ?string $badId = null,
    ) {
    }

    /**
     * A record the target site has before the import, found by its handle when given.
     */
    public function has(string $kind, string $id, ?string $handle = null): void
    {
        $this->records[$kind][$id] = null;

        if (null !== $handle) {
            $this->handles[$kind.':'.$handle] = $id;
        }
    }

    public function delete(string $kind, string $id): void
    {
        unset($this->records[$kind][$id]);
    }

    public function record(string $kind, string $id): ?Incoming
    {
        return $this->records[$kind][$id] ?? null;
    }

    #[Override]
    public function exists(string $kind, string $targetId): bool
    {
        return \array_key_exists($targetId, $this->records[$kind] ?? []);
    }

    #[Override]
    public function find(Item $item): ?string
    {
        $handle = $item->fields['handle'] ?? null;

        return \is_string($handle) ? ($this->handles[$item->ref->kind.':'.$handle] ?? null) : null;
    }

    #[Override]
    public function create(Incoming $incoming): string
    {
        $id = $this->badId ?? 't'.++$this->next;
        $this->records[$incoming->item->ref->kind][$id] = $incoming;
        $this->calls[] = 'create '.$incoming->item->ref->key();

        return $id;
    }

    #[Override]
    public function update(string $targetId, Incoming $incoming): void
    {
        $this->records[$incoming->item->ref->kind][$targetId] = $incoming;
        $this->calls[] = 'update '.$targetId;
    }

    #[Override]
    public function addressOf(string $kind, string $targetId): ?string
    {
        return \in_array($kind, $this->withoutAddress, true) ? null : 'https://target.example/'.$kind.'/'.$targetId;
    }
}
