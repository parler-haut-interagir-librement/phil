<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Tests\Functional\App;

use Doctrine\DBAL\Connection;
use Phil\Reputation\Event\ReputationChanged;
use Phil\Reputation\Event\SerialVotingDetected;

/**
 * A listener of the application: the events it heard, and whether a transaction was still open.
 */
final class Heard
{
    /**
     * @var list<array{class-string, bool}>
     */
    public array $events = [];

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function __invoke(ReputationChanged|SerialVotingDetected $event): void
    {
        $this->events[] = [$event::class, $this->connection->isTransactionActive()];
    }
}
