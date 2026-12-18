<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Infrastructure\Doctrine;

use Closure;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\GuardianConsent\Contract\Transactions;
use Throwable;

/**
 * The transactions of the entity manager's connection, the one the stores write through. The stores detach every
 * record they touch, even on a failed flush, so a rollback leaves nothing of theirs in the identity map to forget: this
 * adapter does not clear the entity manager, whose other entities belong to the application.
 */
final readonly class DoctrineTransactions implements Transactions
{
    public function __construct(
        private EntityManagerInterface $entities,
    ) {
    }

    #[Override]
    public function run(Closure $work): mixed
    {
        $connection = $this->entities->getConnection();
        $connection->beginTransaction();

        try {
            $result = $work();
            $connection->commit();
        } catch (Throwable $throwable) {
            $connection->rollBack();

            throw $throwable;
        }

        return $result;
    }
}
