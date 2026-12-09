<?php

declare(strict_types=1);

namespace Phil\AdminNotes;

use Phil\AdminNotes\Exception\InvalidNote;

/**
 * A record of the application a note is attached to, never copied: its type, such as `member`, `order`, `group` or
 * `ticket`, and its identifier within that type.
 *
 * The type is 1 to 32 characters among lowercase ASCII letters, digits, `_` and `-`, starting with a letter; the
 * identifier is 1 to 191 bytes of printable UTF-8.
 */
final readonly class RecordRef
{
    public const int MAX_ID_LENGTH = 191;

    public function __construct(
        public string $type,
        public string $id,
    ) {
        if (1 !== preg_match('/^[a-z][a-z0-9_-]{0,31}$/D', $type)) {
            throw InvalidNote::because('The type of a record is 1 to 32 lowercase letters, digits, "_" or "-", starting with a letter.');
        }

        if ('' === trim($id) || \strlen($id) > self::MAX_ID_LENGTH || !mb_check_encoding($id, 'UTF-8') || 1 === preg_match('/\p{C}/u', $id)) {
            throw InvalidNote::because(\sprintf('The identifier of a record is 1 to %d bytes of printable UTF-8.', self::MAX_ID_LENGTH));
        }
    }

    /**
     * The record as one string, `type:id`, unique among records: the type holds no colon.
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
