<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Domain\Exception;

use RuntimeException;

/**
 * The election changed between its reading and the write that followed — another candidacy, another phase —, and
 * nothing was written: read it again and retry.
 */
final class ElectionChanged extends RuntimeException implements ElectionsExceptionInterface
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('The election "%s" changed while it was being written; nothing was written.', $id));
    }
}
