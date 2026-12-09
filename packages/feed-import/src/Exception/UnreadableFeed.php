<?php

declare(strict_types=1);

namespace Phil\FeedImport\Exception;

use RuntimeException;

/**
 * A text the reader refuses as a whole: larger than its bytes, not well-formed XML, declaring entities, or not an RSS
 * or Atom feed. `tooLarge` tells the first case from the others.
 */
final class UnreadableFeed extends RuntimeException implements FeedImportException
{
    public function __construct(
        string $message,
        public readonly bool $tooLarge = false,
    ) {
        parent::__construct($message);
    }

    public static function tooLarge(int $bytes, int $max): self
    {
        return new self(\sprintf('The feed holds %d bytes, more than the %d the reader reads.', $bytes, $max), true);
    }

    public static function entities(): self
    {
        return new self('The feed declares entities or an internal document type, which the reader never expands.');
    }

    public static function malformed(string $reason): self
    {
        return new self(\sprintf('The feed is not well-formed XML: %s', $reason));
    }

    public static function notAFeed(string $root): self
    {
        return new self(\sprintf('The document is not an RSS or Atom feed: its root element is "%s".', $root));
    }
}
