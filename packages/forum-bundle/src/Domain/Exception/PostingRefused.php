<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Exception;

use RuntimeException;

/**
 * A thread or a reply the forum does not take now: the thread is closed or archived, the slow mode asks to wait, a new
 * account reached its daily limit or may not post links. `retryAfter` says in how many seconds a wait ends, when one
 * does.
 */
final class PostingRefused extends RuntimeException implements ForumExceptionInterface
{
    public function __construct(
        string $message,
        public readonly ?int $retryAfter,
    ) {
        parent::__construct($message);
    }

    public static function because(string $reason): self
    {
        return new self($reason, null);
    }

    public static function wait(string $reason, int $seconds): self
    {
        return new self($reason, max(1, $seconds));
    }
}
