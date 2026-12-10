<?php

declare(strict_types=1);

namespace Phil\LiveChat\Exception;

use InvalidArgumentException;

/**
 * A limit of the live chat is not a positive number.
 */
final class InvalidLimit extends InvalidArgumentException implements LiveChatExceptionInterface
{
    public static function of(string $name): self
    {
        return new self(\sprintf('The limit "%s" is a positive number.', $name));
    }
}
