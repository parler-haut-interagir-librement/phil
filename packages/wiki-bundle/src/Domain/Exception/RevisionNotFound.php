<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Domain\Exception;

use RuntimeException;

/**
 * The page has no revision of the number given.
 */
final class RevisionNotFound extends RuntimeException implements WikiExceptionInterface
{
    public static function of(string $pageId, int $number): self
    {
        return new self(\sprintf('The page "%s" has no revision %d.', $pageId, $number));
    }
}
