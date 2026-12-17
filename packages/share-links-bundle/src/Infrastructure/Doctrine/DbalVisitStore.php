<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Override;
use Phil\ShareLinks\Contract\VisitStore;
use Phil\ShareLinks\Exception\InvalidShareLink;
use Phil\ShareLinks\VisitCount;

/**
 * The openings in the visits table of ShareLinkTables: one row per link, day and fingerprint, whose number of openings
 * grows by an `UPDATE`, so that two openings at once both count whatever the isolation level.
 */
final readonly class DbalVisitStore implements VisitStore
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function record(string $linkId, string $day, string $fingerprint): void
    {
        if ($this->increment($linkId, $day, $fingerprint)) {
            return;
        }

        try {
            $this->connection->insert(ShareLinkTables::VISITS, ['link_id' => $linkId, 'day' => $day, 'fingerprint' => $fingerprint, 'openings' => 1]);
        } catch (UniqueConstraintViolationException) {
            // Another opening of the same visitor inserted the row first.
            $this->increment($linkId, $day, $fingerprint);
        }
    }

    #[Override]
    public function count(string $linkId): VisitCount
    {
        return new VisitCount(
            $this->number('SELECT COALESCE(SUM(openings), 0) FROM '.ShareLinkTables::VISITS.' WHERE link_id = ?', $linkId),
            $this->number('SELECT COUNT(*) FROM '.ShareLinkTables::VISITS.' WHERE link_id = ?', $linkId),
        );
    }

    private function number(string $sql, string $linkId): int
    {
        $value = $this->connection->fetchOne($sql, [$linkId]);

        return is_numeric($value) ? (int) $value : throw InvalidShareLink::because('a count of visits is not a number');
    }

    private function increment(string $linkId, string $day, string $fingerprint): bool
    {
        return 1 === (int) $this->connection->executeStatement(
            'UPDATE '.ShareLinkTables::VISITS.' SET openings = openings + 1 WHERE link_id = ? AND day = ? AND fingerprint = ?',
            [$linkId, $day, $fingerprint],
        );
    }
}
