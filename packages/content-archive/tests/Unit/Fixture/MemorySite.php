<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Tests\Unit\Fixture;

use Override;
use Phil\ContentArchive\Contract\CurrentContentsInterface;
use Phil\ContentArchive\CurrentContent;
use Phil\ContentTransfer\Contract\TargetSiteInterface;
use Phil\ContentTransfer\Incoming;
use Phil\ContentTransfer\Item;
use RuntimeException;

/**
 * A target site in memory: records at `https://b.example/<kind>/<id>`, which it also gives as its current contents.
 */
final class MemorySite implements CurrentContentsInterface, TargetSiteInterface
{
    /**
     * @var array<string, array{fields: array<string, mixed>, references: list<string>|null}> by `kind:id`
     */
    public array $records = [];

    /**
     * @var list<string>
     */
    public array $calls = [];

    /**
     * How many more writes it takes before it fails; null for no limit.
     */
    public ?int $failsAfter = null;

    public bool $knowsReferences = true;

    public bool $hasAddresses = true;

    /**
     * @param array<string, mixed> $fields
     */
    public function has(string $kind, string $id, array $fields = []): void
    {
        $this->records[$kind.':'.$id] = ['fields' => $fields, 'references' => []];
    }

    #[Override]
    public function current(string $kind, string $targetId): ?CurrentContent
    {
        $record = $this->records[$kind.':'.$targetId] ?? null;

        return null === $record ? null : new CurrentContent($record['fields'], $this->knowsReferences ? $record['references'] : null);
    }

    #[Override]
    public function exists(string $kind, string $targetId): bool
    {
        return isset($this->records[$kind.':'.$targetId]);
    }

    #[Override]
    public function find(Item $item): ?string
    {
        foreach ($this->records as $key => $record) {
            if (isset($item->fields['handle']) && ($record['fields']['handle'] ?? null) === $item->fields['handle']) {
                return explode(':', $key, 2)[1];
            }
        }

        return null;
    }

    #[Override]
    public function create(Incoming $incoming): string
    {
        $id = 'n'.$incoming->item->ref->id;
        $this->write('create', $id, $incoming);

        return $id;
    }

    #[Override]
    public function update(string $targetId, Incoming $incoming): void
    {
        $this->write('update', $targetId, $incoming);
    }

    #[Override]
    public function addressOf(string $kind, string $targetId): ?string
    {
        return $this->hasAddresses ? 'https://b.example/'.$kind.'/'.$targetId : null;
    }

    private function write(string $call, string $id, Incoming $incoming): void
    {
        if (0 === $this->failsAfter) {
            throw new RuntimeException('The disk is full.');
        }

        $this->failsAfter = null === $this->failsAfter ? null : $this->failsAfter - 1;
        $references = [];

        foreach ($incoming->references as $key => $target) {
            if (null !== $target) {
                $references[] = explode(':', $key, 2)[0].':'.$target;
            }
        }

        $this->records[$incoming->item->ref->kind.':'.$id] = ['fields' => $incoming->fields, 'references' => $references];
        $this->calls[] = $call.' '.$incoming->item->ref->kind.':'.$id;
    }
}
