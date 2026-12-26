<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Override;
use Phil\OwnershipTransfer\Contract\TransactionInterface;

/**
 * A transaction of the connection that keeps the transfers, a savepoint when the application's is open. The owner
 * registry is part of it when it writes on this connection.
 */
final readonly class DbalTransaction implements TransactionInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function run(callable $work): void
    {
        $this->connection->transactional(static function () use ($work): void {
            $work();
        });
    }
}
