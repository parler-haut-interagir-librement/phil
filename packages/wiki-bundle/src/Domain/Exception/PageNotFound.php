<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Domain\Exception;

use RuntimeException;

/**
 * No page goes by the identifier or the slug given.
 */
final class PageNotFound extends RuntimeException implements WikiExceptionInterface
{
    public static function of(string $page): self
    {
        return new self(\sprintf('No page goes by "%s".', mb_scrub(mb_substr($page, 0, 40))));
    }
}
