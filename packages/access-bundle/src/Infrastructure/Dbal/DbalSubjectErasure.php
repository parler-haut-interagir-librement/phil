<?php

declare(strict_types=1);

namespace Phil\AccessBundle\Infrastructure\Dbal;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Override;
use Phil\AccessBundle\Application\Contract\SubjectErasure;
use Phil\AccessBundle\Application\Contract\TuplePartitions;
use Phil\AccessBundle\Domain\Exception\InvalidAccess;
use Phil\Resource\ResourceReference;
use Phil\ResourcePermissions\Partition;

/**
 * Deletes the tuples of a subject from the table of `phil/resource-permissions`' `DbalTupleStore`, one partition after
 * the other, so that each statement reads the index of the subjects, which starts with the partition. One transaction
 * holds them all, a savepoint when the caller has one open.
 */
final readonly class DbalSubjectErasure implements SubjectErasure
{
    private string $table;

    public function __construct(
        private Connection $connection,
        string $table,
        private TuplePartitions $partitions,
    ) {
        if (1 !== preg_match('/^[a-z_][a-z0-9_]{0,62}$/D', $table)) {
            throw InvalidAccess::because(\sprintf('"%s" is not a table name: up to 63 lowercase letters, digits or "_", not starting with a digit.', $table));
        }

        $this->table = $table;
    }

    #[Override]
    public function forget(ResourceReference $subject, array $kinds): int
    {
        return $this->connection->transactional(function () use ($subject, $kinds): int {
            $deleted = 0;

            foreach ([Partition::DEFAULT, ...$this->partitions->partitions()] as $partition) {
                $deleted += $this->count($this->connection->executeStatement(
                    \sprintf('DELETE FROM %s WHERE scope = ? AND subject_kind = ? AND subject_id = ? AND object_kind IN (?)', $this->table),
                    [$partition, $subject->key, $subject->id, $kinds],
                    [ParameterType::STRING, ParameterType::STRING, ParameterType::STRING, ArrayParameterType::STRING],
                ));
            }

            return $deleted;
        });
    }

    private function count(int|string $rows): int
    {
        return (int) $rows;
    }
}
