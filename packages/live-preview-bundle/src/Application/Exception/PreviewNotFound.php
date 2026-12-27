<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Application\Exception;

use RuntimeException;

/**
 * No preview to show: the target, its mode or its subject does not exist, or the person may not preview the subject. The
 * four are told the same way, so that an answer never says which subjects exist.
 */
final class PreviewNotFound extends RuntimeException implements LivePreviewException
{
    public static function create(): self
    {
        return new self('There is no such preview.');
    }
}
