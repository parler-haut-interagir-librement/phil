<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Tests\Unit\Fixture;

use Doctrine\DBAL\Connection;
use Override;
use Phil\OwnershipTransfer\Contract\OwnerRegistryInterface;
use Phil\OwnershipTransfer\ResourceRef;

/**
 * The registry of an application that keeps its owners on the connection of the transfers.
 */
final readonly class DbalOwnerRegistry implements OwnerRegistryInterface
{
    public function __construct(
        private Connection $connection,
    ) {
        $connection->executeStatement('CREATE TABLE owners (resource VARCHAR(224) PRIMARY KEY, member VARCHAR(191))');
    }

    public function own(ResourceRef $resource, string $member): void
    {
        $this->connection->delete('owners', ['resource' => $resource->key()]);
        $this->connection->insert('owners', ['resource' => $resource->key(), 'member' => $member]);
    }

    #[Override]
    public function ownerOf(ResourceRef $resource): ?string
    {
        $member = $this->connection->fetchOne('SELECT member FROM owners WHERE resource = ?', [$resource->key()]);

        return \is_string($member) ? $member : null;
    }

    #[Override]
    public function transfer(ResourceRef $resource, ?string $from, string $to, ?string $keptRole): void
    {
        $this->own($resource, $to);
    }
}
