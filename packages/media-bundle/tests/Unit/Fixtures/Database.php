<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Fixtures;

use Doctrine\DBAL\Configuration as DbalConfiguration;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Types\TypeRegistry;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\DefaultTypedFieldMapper;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\MediaBundle\Domain\ValueObject\MediaId;
use Phil\MediaBundle\Infrastructure\Doctrine\MediaType;

/**
 * An entity manager on an SQLite database in memory, with the bundle's tables, and those of the test records.
 */
final class Database
{
    /**
     * @param bool             $records     with the test entities that show media in `MediaId` columns, of type `phil_media`
     * @param list<Middleware> $middlewares around the connection, to watch its queries
     */
    public static function entityManager(bool $records = false, array $middlewares = []): EntityManager
    {
        // A configuration without a type provider of its own gives the static registry of DBAL.
        $registry = new DbalConfiguration()->getTypeProvider();
        \assert($registry instanceof TypeRegistry);

        if (!$registry->has(MediaType::NAME)) {
            $registry->register(MediaType::NAME, MediaType::class);
        }

        $config = new Configuration();
        $config->setMetadataDriverImpl(new AttributeDriver($records ? [\dirname(__DIR__, 3).'/src/Domain/Model', __DIR__.'/Entity'] : [\dirname(__DIR__, 3).'/src/Domain/Model']));
        $config->enableNativeLazyObjects(true);
        // The typed field mapper the bundle chains under DoctrineBundle: a `MediaId` column names no type.
        $config->setTypedFieldMapper(new DefaultTypedFieldMapper([MediaId::class => MediaType::NAME]));
        $config->setMiddlewares($middlewares);

        $entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config), $config);
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

        return $entityManager;
    }
}
