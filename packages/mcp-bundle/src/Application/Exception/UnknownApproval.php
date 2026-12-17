<?php

declare(strict_types=1);

namespace Phil\McpBundle\Application\Exception;

use Phil\McpBundle\Domain\Exception\McpException;
use RuntimeException;

final class UnknownApproval extends RuntimeException implements McpException
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('No approval "%s" is waiting: it was never asked, or it expired.', $id));
    }
}
