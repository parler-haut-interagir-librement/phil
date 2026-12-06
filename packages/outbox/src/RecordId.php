<?php

declare(strict_types=1);

namespace Phil\Outbox;

use Override;
use Phil\Outbox\Exception\InvalidRecord;
use Stringable;
use Symfony\Component\Uid\Uuid;

/**
 * The stable identifier of a record: a UUID v7 in lowercase RFC 9562 form, 36 characters ordered by creation time. A
 * listener reads it to tell a record delivered again from a new one, since the relay delivers each record at least
 * once. A record written before 0.3.1 keeps its 32 lowercase hexadecimal digits, still read.
 */
final readonly class RecordId implements Stringable
{
    /** The shape of an identifier: a lowercase UUID, or the 32 lowercase hexadecimal digits of before 0.3.1. */
    public const string PATTERN = '/^(?:[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}|[0-9a-f]{32})$/D';

    /** The longest identifier, in bytes. */
    public const int MAX_LENGTH = 36;

    /**
     * @param non-empty-string $value
     */
    private function __construct(
        public string $value,
    ) {
    }

    #[Override]
    public function __toString(): string
    {
        return $this->value;
    }

    /**
     * A new identifier: a UUID v7.
     */
    public static function generate(): self
    {
        return new self(Uuid::v7()->toRfc4122());
    }

    /**
     * @throws InvalidRecord when the value is neither a lowercase UUID nor 32 lowercase hexadecimal digits
     */
    public static function fromString(string $value): self
    {
        if (1 !== preg_match(self::PATTERN, $value)) {
            throw InvalidRecord::because(\sprintf('"%s" is not a record identifier: a lowercase UUID, or 32 lowercase hexadecimal digits.', mb_strimwidth($value, 0, 40, '…')));
        }

        return new self($value);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
