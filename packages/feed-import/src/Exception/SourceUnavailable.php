<?php

declare(strict_types=1);

namespace Phil\FeedImport\Exception;

use Phil\FeedImport\Source\FailureKind;
use RuntimeException;
use Throwable;

/**
 * A source that gave no feed this time: unreachable, refused, answering with an error, too large, or not a feed. The
 * importer keeps what it knew of the source, and dates the failure. `retryAfter` is the delay, in seconds, that a
 * `Retry-After` header asked for with a `429` or a `503`.
 */
final class SourceUnavailable extends RuntimeException implements FeedImportException
{
    public function __construct(
        public readonly FailureKind $kind,
        string $message,
        public readonly ?int $status = null,
        public readonly ?int $retryAfter = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }

    public static function of(FailureKind $kind, string $message, ?Throwable $previous = null): self
    {
        return new self($kind, $message, previous: $previous);
    }

    public static function status(string $shown, int $status, ?int $retryAfter = null): self
    {
        return new self(FailureKind::Status, \sprintf('"%s" answered with the status %d.', $shown, $status), $status, $retryAfter);
    }
}
