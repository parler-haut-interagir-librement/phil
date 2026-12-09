<?php

declare(strict_types=1);

namespace Phil\ContentTransfer;

use Phil\ContentTransfer\Exception\InvalidTransfer;

/**
 * An item of the source site, by kind and identifier: `page:42`, `media:7f3c`, `author:ana`. The identifier is the
 * source site's own and stable one: it is how the target site recognizes, at the next transfer, an item it already
 * received.
 */
final readonly class ItemRef
{
    public function __construct(
        public string $kind,
        public string $id,
    ) {
        Identifier::kind($kind);
        Identifier::id($id);
    }

    /**
     * Reads an item back from its key, `kind:id`.
     */
    public static function fromKey(string $key): self
    {
        $parts = explode(':', $key, 2);

        if (2 !== \count($parts)) {
            throw InvalidTransfer::because('The key of an item is its kind and its identifier, joined by ":".');
        }

        return new self($parts[0], $parts[1]);
    }

    /**
     * The item as one string, `kind:id`, unique among items: the kind holds no colon.
     */
    public function key(): string
    {
        return $this->kind.':'.$this->id;
    }

    public function equals(self $other): bool
    {
        return $this->key() === $other->key();
    }
}
