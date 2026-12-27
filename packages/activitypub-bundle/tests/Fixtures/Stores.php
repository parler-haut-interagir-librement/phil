<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Fixtures;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Phil\ActivitypubBundle\Domain\Contract\ActorKeyStore;
use Phil\ActivitypubBundle\Domain\Contract\FollowerStore;
use Phil\ActivitypubBundle\Domain\Contract\FollowingStore;
use Phil\ActivitypubBundle\Domain\Contract\FollowRequestStore;
use Phil\ActivitypubBundle\Domain\Contract\ObjectStore;
use Phil\ActivitypubBundle\Domain\Contract\SeenSignatureStore;
use Phil\ActivitypubBundle\Domain\Contract\ServerFailureStore;
use Phil\ActivitypubBundle\Domain\Contract\SignatureVersionStore;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\DbalActorKeyStore;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\DbalFollowerStore;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\DbalFollowingStore;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\DbalFollowRequestStore;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\DbalObjectStore;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\DbalSeenSignatureStore;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\DbalServerFailureStore;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\DbalSignatureVersionStore;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\FederationTables;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\KeySeal;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryActorKeyStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryFollowerStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryFollowingStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryFollowRequestStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryObjectStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemorySeenSignatureStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryServerFailureStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemorySignatureVersionStore;

/**
 * The eight stores of the bundle, in memory or in one database.
 */
final readonly class Stores
{
    public const string SECRET = 'MDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3ODlhYmNkZWY=';

    private function __construct(
        public FollowerStore $followers,
        public FollowRequestStore $requests,
        public FollowingStore $following,
        public ObjectStore $objects,
        public ServerFailureStore $failures,
        public ActorKeyStore $keys,
        public SignatureVersionStore $versions,
        public SeenSignatureStore $seen,
    ) {
    }

    public static function inMemory(): self
    {
        return new self(
            new InMemoryFollowerStore(),
            new InMemoryFollowRequestStore(),
            new InMemoryFollowingStore(),
            new InMemoryObjectStore(),
            new InMemoryServerFailureStore(),
            new InMemoryActorKeyStore(),
            new InMemorySignatureVersionStore(),
            new InMemorySeenSignatureStore(),
        );
    }

    /**
     * Makes the tables anew in the database.
     */
    public static function in(Connection $connection): self
    {
        $manager = $connection->createSchemaManager();

        foreach (FederationTables::configure(Schema::editor()->create(), $connection->getDatabasePlatform())->getTables() as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS '.$table->getObjectName()->toString());
            $manager->createTable($table);
        }

        return new self(
            new DbalFollowerStore($connection),
            new DbalFollowRequestStore($connection),
            new DbalFollowingStore($connection),
            new DbalObjectStore($connection),
            new DbalServerFailureStore($connection),
            new DbalActorKeyStore($connection, new KeySeal(self::SECRET)),
            new DbalSignatureVersionStore($connection),
            new DbalSeenSignatureStore($connection),
        );
    }
}
