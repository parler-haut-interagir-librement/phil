<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Application\Exception;

use Phil\PressKitBundle\Domain\Exception\PressKitException;
use RuntimeException;

/**
 * The archive of a kit could not be written: its files exceed the size allowed, or the ZIP file could not be made.
 */
final class ArchiveFailed extends RuntimeException implements PressKitException
{
    public static function tooLarge(string $kit, int $max): self
    {
        return new self(\sprintf('The files of the press kit "%s" exceed the %d bytes an archive may hold.', $kit, $max));
    }

    public static function unwritable(string $path): self
    {
        return new self(\sprintf('The archive "%s" cannot be written.', $path));
    }
}
