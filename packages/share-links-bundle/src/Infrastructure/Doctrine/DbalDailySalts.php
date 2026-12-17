<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Override;
use Phil\ShareLinks\Contract\DailySalts;

/**
 * The salt of the day in the salts table of ShareLinkTables, shared by every server. The first opening of a day draws
 * it and deletes the salts of the days before, after which no fingerprint of those days can be tied to an address.
 */
final readonly class DbalDailySalts implements DailySalts
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function saltFor(string $day): string
    {
        $salt = $this->stored($day);
        if (null !== $salt) {
            return $salt;
        }

        try {
            $this->connection->insert(ShareLinkTables::SALTS, ['day' => $day, 'salt' => sodium_bin2hex(random_bytes(32))]);
        } catch (UniqueConstraintViolationException) {
            // Another server drew the salt of the day first; its salt is the one every server uses.
        }

        $this->connection->executeStatement('DELETE FROM '.ShareLinkTables::SALTS.' WHERE day < ?', [$day]);

        return $this->stored($day) ?? '';
    }

    private function stored(string $day): ?string
    {
        $salt = $this->connection->fetchOne('SELECT salt FROM '.ShareLinkTables::SALTS.' WHERE day = ?', [$day]);

        return \is_string($salt) ? $salt : null;
    }
}
