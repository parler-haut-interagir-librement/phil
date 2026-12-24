<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Domain\Exception;

use Phil\Ddd\Exception\DomainError;
use RuntimeException;

/**
 * Anchors that were written and cannot be read back whole. A trail compared with the ones left could pass for sound:
 * nothing is verified nor purged until they read again.
 */
final class UnreadableAnchors extends RuntimeException implements DomainError
{
    public static function in(string $place): self
    {
        return new self(\sprintf('The anchors of %s cannot be read.', $place));
    }

    public static function atLine(string $file, int $line): self
    {
        return new self(\sprintf('Line %d of %s is not an anchor: the file was damaged or changed.', $line, $file));
    }
}
