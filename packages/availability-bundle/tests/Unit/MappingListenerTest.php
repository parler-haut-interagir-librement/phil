<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Tests\Unit;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Mapping\ClassMetadata;
use Phil\AvailabilityBundle\Domain\Model\ResourceProfile;
use Phil\AvailabilityBundle\Domain\Model\StoredAbsence;
use Phil\AvailabilityBundle\Infrastructure\Doctrine\MappingListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(MappingListener::class)]
final class MappingListenerTest extends TestCase
{
    public function testThePrefixNamesTheTablesOfTheBundleAlone(): void
    {
        self::assertSame('site_absence', $this->load(StoredAbsence::class, new PostgreSQLPlatform(), 'site_')->getTableName());
        self::assertSame('kept', $this->load(StoredAbsence::class, new PostgreSQLPlatform())->getTableName());
        self::assertSame('kept', $this->load(stdClass::class, new MySQLPlatform(), 'site_')->getTableName());
    }

    public function testAnIdentifierIsComparedByteByByteOnMySql(): void
    {
        $binary = ['fixed' => true, 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_bin'];

        self::assertSame($binary, $this->load(ResourceProfile::class, new MySQLPlatform())->getFieldMapping('person')->options);
        self::assertSame($binary, $this->load(ResourceProfile::class, new MariaDBPlatform())->getFieldMapping('person')->options);
        self::assertSame(['fixed' => true], $this->load(ResourceProfile::class, new PostgreSQLPlatform())->getFieldMapping('person')->options);
        self::assertSame(['fixed' => true], $this->load(StoredAbsence::class, new MySQLPlatform())->getFieldMapping('person')->options);
    }

    /**
     * @param class-string $class
     *
     * @return ClassMetadata<object>
     */
    private function load(string $class, AbstractPlatform $platform, string $prefix = MappingListener::PREFIX): ClassMetadata
    {
        $metadata = new ClassMetadata($class);
        $metadata->setPrimaryTable(['name' => 'kept']);
        $metadata->mapField(['fieldName' => 'person', 'type' => 'string', 'options' => ['fixed' => true]]);

        $connection = self::createStub(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn($platform);
        $manager = self::createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($connection);
        new MappingListener($prefix)->loadClassMetadata(new LoadClassMetadataEventArgs($metadata, $manager));

        return $metadata;
    }
}
