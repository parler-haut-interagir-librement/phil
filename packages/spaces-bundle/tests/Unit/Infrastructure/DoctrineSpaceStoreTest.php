<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Override;
use Phil\SpacesBundle\Domain\Model\StoredSpace;
use Phil\SpacesBundle\Infrastructure\Doctrine\DoctrineSpaceStore;
use Phil\SpacesBundle\Tests\Unit\Fixture\StoreContract;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The store on SQLite, in memory.
 */
#[CoversClass(DoctrineSpaceStore::class)]
#[CoversClass(StoredSpace::class)]
final class DoctrineSpaceStoreTest extends StoreContract
{
    /**
     * MEDIUMTEXT on MySQL and MariaDB, whose TEXT holds 64 KiB: a document may hold 1 MiB.
     */
    public function testTheDocumentPassesATextOfMySql(): void
    {
        self::assertSame(16_777_215, $this->entityManager->getClassMetadata(StoredSpace::class)->getFieldMapping('document')->length);
    }

    #[Override]
    protected function connect(): Connection
    {
        return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    }
}
