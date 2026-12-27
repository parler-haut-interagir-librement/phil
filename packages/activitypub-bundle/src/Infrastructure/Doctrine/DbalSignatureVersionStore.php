<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Phil\ActivitypubBundle\Domain\Contract\SignatureVersionStore;
use Phil\ActivitypubBundle\Domain\SignatureVersion;

/**
 * The generation of signatures each server accepted, in the table `phil_activitypub_signature_versions`.
 */
final readonly class DbalSignatureVersionStore implements SignatureVersionStore
{
    private Rows $rows;

    public function __construct(
        private Connection $connection,
    ) {
        $this->rows = new Rows($connection);
    }

    public function find(string $host): ?SignatureVersion
    {
        $version = $this->connection->fetchOne('SELECT version FROM '.FederationTables::SIGNATURE_VERSIONS.' WHERE host_hash = ?', [FederationTables::hashOf($host)]);

        return \is_string($version) ? SignatureVersion::tryFrom($version) : null;
    }

    public function save(string $host, SignatureVersion $version): void
    {
        $this->rows->save(FederationTables::SIGNATURE_VERSIONS, ['host_hash' => FederationTables::hashOf($host)], ['host' => $host, 'version' => $version->value]);
    }
}
