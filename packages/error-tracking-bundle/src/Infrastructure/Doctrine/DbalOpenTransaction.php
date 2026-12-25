<?php

declare(strict_types=1);

namespace Phil\ErrorTrackingBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Override;
use Phil\ErrorTrackingBundle\Application\Contract\OpenTransaction;

/**
 * The transaction of the connection the store writes on.
 */
final readonly class DbalOpenTransaction implements OpenTransaction
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function isOpen(): bool
    {
        return $this->connection->isTransactionActive();
    }
}
