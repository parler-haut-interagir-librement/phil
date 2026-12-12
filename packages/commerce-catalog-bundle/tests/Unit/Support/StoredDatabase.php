<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Tests\Unit\Support;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Logging\Middleware;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\DoctrineBehaviours\TranslationListener;

/**
 * An entity manager on an SQLite database in memory, with the tables of the module: what reads the translations reads
 * them from rows. The statements it runs go to the log given.
 */
final class StoredDatabase
{
    public static function entityManager(?QueryLog $queries = null): EntityManager
    {
        $config = new Configuration();

        if ($queries instanceof QueryLog) {
            $config->setMiddlewares([new Middleware($queries)]);
        }

        $config->setMetadataDriverImpl(new AttributeDriver([\dirname(__DIR__, 3).'/src/Domain/Model']));
        $config->enableNativeLazyObjects(true);
        $config->setProxyDir(sys_get_temp_dir());
        $config->setProxyNamespace('Phil\CommerceCatalogBundle\Tests\Proxies');

        $manager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config), $config);
        $manager->getEventManager()->addEventListener([Events::loadClassMetadata], new TranslationListener());
        new SchemaTool($manager)->createSchema($manager->getMetadataFactory()->getAllMetadata());

        return $manager;
    }
}
