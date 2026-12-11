<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Exception;

use RuntimeException;

/**
 * A lifecycle state saved or removed at a revision another process has already moved past: the next run reads it again.
 */
final class StaleLifecycleState extends RuntimeException implements AccountLifecycleExceptionInterface
{
    public static function at(string $accountId, int $expected, ?int $stored): self
    {
        return new self(\sprintf(
            'The lifecycle state of account "%s" was read at revision %d but the store holds %s.',
            $accountId,
            $expected,
            null === $stored ? 'none' : 'revision '.$stored,
        ));
    }
}
