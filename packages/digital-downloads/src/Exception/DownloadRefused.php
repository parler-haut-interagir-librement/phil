<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads\Exception;

use RuntimeException;

/**
 * A link or a download was refused. The message is for the logs; the buyer is told only that the link no longer works
 * and is sent back to their download page, which gives a fresh one.
 */
final class DownloadRefused extends RuntimeException implements DownloadsException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
