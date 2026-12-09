<?php

declare(strict_types=1);

namespace Phil\EasyRead;

use Phil\EasyRead\Exception\InvalidVersion;

/**
 * The content item a version simplifies, never copied: its type, such as `page`, `article` or `lesson`, and its
 * identifier within that type.
 *
 * The type is 1 to 32 characters among lowercase ASCII letters, digits, `_` and `-`, starting with a letter; the
 * identifier is 1 to 191 bytes of printable UTF-8.
 */
final readonly class ContentRef
{
    public function __construct(
        public string $type,
        public string $id,
    ) {
        if (1 !== preg_match('/^[a-z][a-z0-9_-]{0,31}$/D', $type)) {
            throw InvalidVersion::because('The type of a content item is 1 to 32 lowercase letters, digits, "_" or "-", starting with a letter.');
        }

        Identifier::member($id);
    }

    /**
     * Reads a content item back from its key, `type:id`.
     */
    public static function fromKey(string $key): self
    {
        $parts = explode(':', $key, 2);

        if (2 !== \count($parts)) {
            throw InvalidVersion::because('The key of a content item is its type and its identifier, joined by ":".');
        }

        return new self($parts[0], $parts[1]);
    }

    /**
     * The content item as one string, `type:id`, unique among content items: the type holds no colon.
     */
    public function key(): string
    {
        return $this->type.':'.$this->id;
    }

    public function equals(self $other): bool
    {
        return $this->key() === $other->key();
    }
}
