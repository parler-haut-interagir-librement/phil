<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\KeyManagement\Fixture;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\ORMSetup;

/**
 * An entity manager on SQLite in memory, its metadata read from the attributes of the classes of some directories.
 */
final class EntityManagers
{
    /**
     * @param list<string> $directories
     */
    public static function of(array $directories): EntityManagerInterface
    {
        $configuration = ORMSetup::createAttributeMetadataConfig($directories, true);
        $configuration->enableNativeLazyObjects(true);

        return new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $configuration), $configuration);
    }
}
