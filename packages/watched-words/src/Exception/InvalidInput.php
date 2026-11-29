<?php

declare(strict_types=1);

namespace Phil\WatchedWords\Exception;

use InvalidArgumentException;

/**
 * A value that the library never accepts: an entry whose identifier, pattern or argument is out of bounds, a regular
 * expression that does not compile or matches an empty text, two entries with one identifier, more entries than
 * allowed, a text that is not UTF-8 or longer than the scanner reads.
 *
 * `entry` names the entry at fault, when there is one, so that a settings page shows the error beside it.
 */
final class InvalidInput extends InvalidArgumentException implements WatchedWordsExceptionInterface
{
    public function __construct(
        string $message,
        public readonly ?string $entry = null,
    ) {
        parent::__construct($message);
    }

    public static function because(string $reason, ?string $entry = null): self
    {
        return new self($reason, $entry);
    }
}
