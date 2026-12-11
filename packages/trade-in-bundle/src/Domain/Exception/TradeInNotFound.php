<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Domain\Exception;

use RuntimeException;

final class TradeInNotFound extends RuntimeException implements TradeInExceptionInterface
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('No trade-in has the identifier "%s".', $id));
    }
}
