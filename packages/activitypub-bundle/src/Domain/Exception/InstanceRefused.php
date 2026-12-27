<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\Exception;

use RuntimeException;

/**
 * An activity from a server the site blocks, or outside the servers it allows.
 */
final class InstanceRefused extends RuntimeException implements ActivitypubException
{
    public static function host(string $host): self
    {
        return new self(\sprintf('The server "%s" is not federated with.', $host));
    }
}
