<?php

declare(strict_types=1);

namespace Phil\VirtualQueue\Exception;

use Phil\VirtualQueue\Refusal;
use RuntimeException;

/**
 * A visitor the line cannot take: it is closed or full, the party is too large, or the ticket is already in it. The
 * reason is a value the application words in its own language.
 */
final class JoinRefused extends RuntimeException implements VirtualQueueExceptionInterface
{
    public function __construct(
        public readonly Refusal $reason,
    ) {
        parent::__construct(\sprintf('The line refuses the ticket: %s.', $reason->value));
    }

    public static function because(Refusal $reason): self
    {
        return new self($reason);
    }
}
