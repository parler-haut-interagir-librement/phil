<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Domain\Exception;

use RuntimeException;

final class ExchangeNotFound extends RuntimeException implements SecretSantaRefusal
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('No exchange "%s".', $id));
    }
}
