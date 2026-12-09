<?php

declare(strict_types=1);

namespace Phil\ContactSync;

use InvalidArgumentException;
use Stringable;

/**
 * The opaque mark of the server's last state of an address book (RFC 6578): given back, it asks only for what
 * changed since. The application stores it beside its cards, a URI of at most 1 024 printable characters.
 */
final readonly class SyncToken implements Stringable
{
    public const int MAX_LENGTH = 1024;

    private function __construct(
        public string $value,
    ) {
    }

    public static function of(string $value): self
    {
        if (1 !== preg_match('/^[\x21-\x7E]{1,'.self::MAX_LENGTH.'}$/D', $value)) {
            throw new InvalidArgumentException(\sprintf('A synchronization token is 1 to %d printable ASCII characters.', self::MAX_LENGTH));
        }

        return new self($value);
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
