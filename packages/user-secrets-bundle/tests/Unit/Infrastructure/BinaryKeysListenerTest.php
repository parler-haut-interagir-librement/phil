<?php

declare(strict_types=1);

namespace Phil\UserSecretsBundle\Tests\Unit\Infrastructure;

use ArrayObject;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\ORMSetup;
use Phil\UserSecretsBundle\Domain\Model\StoredSecret;
use Phil\UserSecretsBundle\Infrastructure\Doctrine\BinaryKeysListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BinaryKeysListener::class)]
final class BinaryKeysListenerTest extends TestCase
{
    public function testTheOwnerAndTheNameCompareByteForByteOnMySqlAndMariaDb(): void
    {
        foreach (['8.4.0' => 'utf8mb4_0900_bin', '11.4.0-MariaDB' => 'utf8mb4_nopad_bin'] as $version => $collation) {
            $metadata = self::manager(['driver' => 'pdo_mysql', 'serverVersion' => $version])->getClassMetadata(StoredSecret::class);

            self::assertSame(['charset' => 'utf8mb4', 'collation' => $collation], $metadata->getFieldMapping('owner')->options);
            self::assertSame(['charset' => 'utf8mb4', 'collation' => $collation], $metadata->getFieldMapping('name')->options);
            self::assertNull($metadata->getFieldMapping('service')->options);
        }
    }

    public function testAnotherEntityOfTheManagerIsLeftAsItIs(): void
    {
        $other = new ClassMetadata(ArrayObject::class);
        $other->mapField(['fieldName' => 'owner', 'type' => 'string']);

        new BinaryKeysListener()->loadClassMetadata(new LoadClassMetadataEventArgs($other, self::manager(['driver' => 'pdo_mysql', 'serverVersion' => '8.4.0'])));

        self::assertNull($other->getFieldMapping('owner')->options);
    }

    public function testTheOtherPlatformsKeepTheirMapping(): void
    {
        foreach ([['driver' => 'pdo_pgsql', 'serverVersion' => '17'], ['driver' => 'pdo_sqlite', 'memory' => true]] as $params) {
            $metadata = self::manager($params)->getClassMetadata(StoredSecret::class);

            self::assertNull($metadata->getFieldMapping('owner')->options);
            self::assertNull($metadata->getFieldMapping('name')->options);
        }
    }

    /**
     * @param array{driver: 'pdo_mysql'|'pdo_pgsql'|'pdo_sqlite', serverVersion?: string, memory?: bool} $params
     */
    public static function manager(array $params): EntityManager
    {
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
        $config->enableNativeLazyObjects(true);

        $manager = new EntityManager(DriverManager::getConnection($params), $config);
        $manager->getEventManager()->addEventListener(Events::loadClassMetadata, new BinaryKeysListener());

        return $manager;
    }
}
