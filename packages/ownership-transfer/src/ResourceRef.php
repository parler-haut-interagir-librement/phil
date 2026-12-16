<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer;

use Phil\OwnershipTransfer\Exception\InvalidTransfer;

/**
 * The resource whose ownership changes hands, never copied: its type, such as `page`, `course`, `group` or `order`, and
 * its identifier within that type.
 *
 * The type is 1 to 32 characters among lowercase ASCII letters, digits, `_` and `-`, starting with a letter; the
 * identifier is 1 to 191 bytes of printable UTF-8, never an email address.
 */
final readonly class ResourceRef
{
    public function __construct(
        public string $type,
        public string $id,
    ) {
        Identifier::name($type, 'The type of a resource');
        Identifier::member($id);
    }

    /**
     * Reads a resource back from its key, `type:id`.
     */
    public static function fromKey(string $key): self
    {
        $parts = explode(':', $key, 2);

        if (2 !== \count($parts)) {
            throw InvalidTransfer::because('The key of a resource is its type and its identifier, joined by ":".');
        }

        return new self($parts[0], $parts[1]);
    }

    /**
     * The resource as one string, `type:id`, unique among resources: the type holds no colon.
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
