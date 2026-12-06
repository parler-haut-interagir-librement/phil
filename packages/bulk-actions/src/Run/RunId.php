<?php

declare(strict_types=1);

namespace Phil\BulkActions\Run;

use Phil\BulkActions\Exception\InvalidInput;
use Symfony\Component\Uid\Uuid;

/**
 * The identifier of a run: a UUID v7 in lowercase RFC 9562 form, the only thing its messages carry.
 *
 * A run confirmed before 0.1.2 keeps its 32 lowercase hexadecimal digits, still read.
 */
final readonly class RunId
{
    private const string PATTERN = '/^(?:[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}|[0-9a-f]{32})$/D';

    private function __construct(public string $value)
    {
    }

    public static function generate(): self
    {
        return new self(Uuid::v7()->toRfc4122());
    }

    public static function fromString(string $value): self
    {
        if (1 !== preg_match(self::PATTERN, $value)) {
            throw InvalidInput::because('run identifier', 'must be a lowercase UUID, or 32 lowercase hexadecimal digits');
        }

        return new self($value);
    }
}
