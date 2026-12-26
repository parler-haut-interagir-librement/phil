<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Phil\ActivitypubBundle\Domain\Contract\SeenSignatureStore;

/**
 * The signatures already received, in the table `phil_activitypub_seen_signatures`, whose primary key settles two
 * requests that arrive together.
 */
final readonly class DbalSeenSignatureStore implements SeenSignatureStore
{
    private Rows $rows;

    public function __construct(
        private Connection $connection,
    ) {
        $this->rows = new Rows($connection);
    }

    public function remember(string $signature, DateTimeImmutable $until, DateTimeImmutable $now): bool
    {
        $this->connection->executeStatement('DELETE FROM '.FederationTables::SEEN_SIGNATURES.' WHERE valid_until < ?', [Rows::date($now)]);

        return $this->rows->insert(FederationTables::SEEN_SIGNATURES, ['signature_hash' => $signature, 'valid_until' => Rows::date($until)]);
    }
}
