<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use UnexpectedValueException;

/**
 * On how many lists of other members someone is, for the export of their data: a number, never the lists nor their
 * owners. Nobody is on a list of their own, the library refuses it.
 */
final readonly class ListPresence
{
    /**
     * @param string $table the lists' table, checked by the configuration; the members' takes its name followed by `_member`
     */
    public function __construct(
        private Connection $connection,
        private string $table,
    ) {
    }

    public function countOf(string $member): int
    {
        $count = $this->connection->fetchOne(\sprintf('SELECT COUNT(*) FROM %s_member WHERE member_id = ?', $this->table), [$member]);

        return is_numeric($count) ? (int) $count : throw new UnexpectedValueException('A count of stored lists is not a number.');
    }
}
