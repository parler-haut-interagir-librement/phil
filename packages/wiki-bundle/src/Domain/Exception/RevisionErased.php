<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Domain\Exception;

use RuntimeException;

/**
 * The revision was erased: its content is read, compared and restored no more.
 */
final class RevisionErased extends RuntimeException implements WikiExceptionInterface
{
    public static function of(string $pageId, int $number): self
    {
        return new self(\sprintf('The revision %d of the page "%s" was erased.', $number, $pageId));
    }
}
