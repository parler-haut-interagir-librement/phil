<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Exception;

use InvalidArgumentException;

/**
 * A document from a platform that is not what its API describes; the message names where.
 */
final class InvalidPayload extends InvalidArgumentException implements ExternalEntitlementsException
{
    public function __construct(
        public readonly string $path,
        public readonly string $reason,
    ) {
        parent::__construct('' === $path
            ? \sprintf('The platform document is invalid: %s.', $reason)
            : \sprintf('The platform document is invalid at %s: %s.', $path, $reason));
    }

    public static function at(string $path, string $reason): self
    {
        return new self($path, $reason);
    }
}
