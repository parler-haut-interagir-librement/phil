<?php

declare(strict_types=1);

namespace Phil\ContentTransfer;

/**
 * The choices made before an import: the strategy of each kind and of each item, one by default, and whether an item
 * the target site received before is updated or kept as the target site has it.
 *
 * By default every item the roots point to is copied and every item received before is updated. An item's own
 * strategy wins over its kind's, which wins over the default. Immutable: each `with…()` gives new rules.
 */
final readonly class Rules
{
    /**
     * @param array<string, Strategy> $byKind
     * @param array<string, Strategy> $byItem
     */
    private function __construct(
        public Strategy $default,
        private array $byKind,
        private array $byItem,
        public bool $keepExisting,
    ) {
    }

    public static function defaults(Strategy $default = Strategy::Copy): self
    {
        return new self($default, [], [], false);
    }

    public function withKind(string $kind, Strategy $strategy): self
    {
        return new self($this->default, [Identifier::kind($kind) => $strategy] + $this->byKind, $this->byItem, $this->keepExisting);
    }

    public function withItem(ItemRef $ref, Strategy $strategy): self
    {
        return new self($this->default, $this->byKind, [$ref->key() => $strategy] + $this->byItem, $this->keepExisting);
    }

    /**
     * Rules under which an item the target site received before is kept as it is there, never updated: the links
     * still point to it.
     */
    public function keepingExisting(bool $keep = true): self
    {
        return new self($this->default, $this->byKind, $this->byItem, $keep);
    }

    public function strategyFor(ItemRef $ref): Strategy
    {
        return $this->byItem[$ref->key()] ?? $this->byKind[$ref->kind] ?? $this->default;
    }
}
