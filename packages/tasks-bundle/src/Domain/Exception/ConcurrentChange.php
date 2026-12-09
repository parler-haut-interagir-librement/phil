<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Domain\Exception;

use RuntimeException;

/**
 * The board or the task changed between its reading and the write that followed — another move, another edit —, and
 * nothing was written: read it again and retry.
 */
final class ConcurrentChange extends RuntimeException implements TasksExceptionInterface
{
    public static function of(string $what, string $id): self
    {
        return new self(\sprintf('The %s "%s" changed while it was being written; nothing was written.', $what, $id));
    }
}
