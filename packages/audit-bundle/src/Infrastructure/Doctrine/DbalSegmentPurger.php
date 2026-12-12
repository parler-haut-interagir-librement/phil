<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Override;
use Phil\AuditBundle\Domain\Contract\SegmentPurger;

/**
 * The purge on the trail's table, through a connection whose account may delete: the one that writes the trail should
 * not.
 */
final readonly class DbalSegmentPurger implements SegmentPurger
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function purge(string $segment, int $throughSequence): int
    {
        return (int) $this->connection->executeStatement(
            \sprintf('DELETE FROM %s WHERE segment = ? AND sequence <= ?', AuditTable::NAME),
            [$segment, $throughSequence],
            [ParameterType::STRING, ParameterType::INTEGER],
        );
    }
}
