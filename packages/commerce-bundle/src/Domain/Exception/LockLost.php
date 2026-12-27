<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Domain\Exception;

use RuntimeException;
use Throwable;

/**
 * The store gave a lock up because what it covers changed since the transaction began: nothing was decided yet, and
 * the whole operation may be run again in a new transaction. MariaDB 11.8 answers so, with its error 1020, where MySQL
 * waits and reads what was committed meanwhile.
 */
final class LockLost extends RuntimeException
{
    public static function on(string $locked, Throwable $previous): self
    {
        return new self(\sprintf('The lock on %s was lost to another transaction: run the operation again in a new one.', $locked), previous: $previous);
    }
}
