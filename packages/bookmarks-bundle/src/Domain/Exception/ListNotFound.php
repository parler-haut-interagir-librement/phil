<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Domain\Exception;

use RuntimeException;

/**
 * No list of the member goes by the identifier given, or no shared list by the link given: a list of another member
 * answers as an unknown one, and the message never repeats a secret link.
 */
final class ListNotFound extends RuntimeException implements BookmarksExceptionInterface
{
    public static function of(string $list): self
    {
        return new self(\sprintf('No list goes by "%s".', mb_scrub(mb_substr($list, 0, 40))));
    }

    public static function shared(): self
    {
        return new self('No list is shared by this link.');
    }
}
