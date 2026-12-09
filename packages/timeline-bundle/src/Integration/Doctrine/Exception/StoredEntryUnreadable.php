<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Integration\Doctrine\Exception;

use Phil\TimelineBundle\Domain\Exception\TimelineExceptionInterface;
use RuntimeException;
use Throwable;

/**
 * A row of the table holds a value the bundle does not write: the table was changed by hand.
 */
final class StoredEntryUnreadable extends RuntimeException implements TimelineExceptionInterface
{
    public static function row(string $table, string $timeline, string $id, ?Throwable $previous = null): self
    {
        return new self(\sprintf('The entry "%s" of the timeline "%s" in the table %s holds a value the bundle does not write.', $id, $timeline, $table), previous: $previous);
    }
}
