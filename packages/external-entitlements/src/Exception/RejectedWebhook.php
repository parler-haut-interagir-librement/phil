<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Exception;

use RuntimeException;

/**
 * A webhook whose signature does not match its body, or whose event is missing: it is not acted upon.
 */
final class RejectedWebhook extends RuntimeException implements ExternalEntitlementsException
{
    public static function because(string $reason): self
    {
        return new self(\sprintf('The webhook is rejected: %s.', $reason));
    }
}
