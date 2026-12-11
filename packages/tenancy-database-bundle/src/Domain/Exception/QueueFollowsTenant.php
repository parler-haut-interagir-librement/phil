<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Domain\Exception;

use LogicException;
use Phil\DddBundle\Domain\Exception\DomainError;

/**
 * A Messenger queue on the connection that follows the active tenant: each message would be written to the database
 * of the tenant it was sent in, while the worker reads the one of no tenant, the shared database, and never finds it.
 */
final class QueueFollowsTenant extends LogicException implements DomainError
{
    public static function onConnection(string $transport, string $connection): self
    {
        return new self(\sprintf('The Messenger transport "%s" is on the Doctrine connection "%s", which follows the active tenant to its database: a message sent in a tenant would be written there, where no worker reads it. Give the queue a connection of its own on the shared database, such as doctrine://messenger, or use Redis.', $transport, $connection));
    }
}
