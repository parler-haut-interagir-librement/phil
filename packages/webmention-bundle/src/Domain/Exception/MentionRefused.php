<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A mention the receiver does not accept: its message says why, in words the sending site can read, and
 * `tooMany()` tells a full queue (answered 429) from a request that is wrong (answered 400).
 */
final class MentionRefused extends InvalidArgumentException implements WebmentionException
{
    public function __construct(string $message, public readonly bool $tooMany = false)
    {
        parent::__construct($message);
    }

    public static function missing(string $parameter): self
    {
        return new self(\sprintf('The parameter "%s" is missing.', $parameter));
    }

    public static function invalidUrl(string $parameter): self
    {
        return new self(\sprintf('The %s is not a public http or https address.', $parameter));
    }

    public static function sameAddress(): self
    {
        return new self('The source and the target are the same address.');
    }

    public static function unknownTarget(): self
    {
        return new self('The target is not a page of this site that accepts mentions.');
    }

    public static function queueFull(): self
    {
        return new self('Too many mentions are waiting to be verified; try again later.', true);
    }
}
