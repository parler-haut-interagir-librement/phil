<?php

declare(strict_types=1);

namespace Phil\Checkin;

use Phil\Checkin\Exception\InvalidCheckin;
use Symfony\Component\Uid\Uuid;

/**
 * The identifier of one scan, drawn by the device that makes it: a scan sent twice — a retry after a lost answer, an
 * offline journal synchronised again — is recorded once, and the second sending is answered with the first decision.
 *
 * Letters, digits, `.`, `_`, `:` and `-`, at most 64 bytes, such as a UUID.
 */
final readonly class ScanId
{
    private function __construct(
        public string $value,
    ) {
    }

    /**
     * @throws InvalidCheckin
     */
    public static function of(string $value): self
    {
        return new self(Identifier::check($value, 'scan identifier'));
    }

    /**
     * A new identifier: a UUID v7 in lowercase RFC 9562 form, 36 characters ordered by creation time.
     */
    public static function generate(): self
    {
        return new self(Uuid::v7()->toRfc4122());
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
