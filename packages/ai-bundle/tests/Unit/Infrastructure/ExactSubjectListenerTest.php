<?php

declare(strict_types=1);

namespace Phil\AiBundle\Tests\Unit\Infrastructure;

use ArrayObject;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\ORMSetup;
use Phil\AiBundle\Domain\Model\JournalEntry;
use Phil\AiBundle\Infrastructure\Doctrine\ExactSubjectListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExactSubjectListener::class)]
final class ExactSubjectListenerTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function servers(): iterable
    {
        yield 'MySQL 8.4' => ['8.4.0', 'utf8mb4_0900_bin'];
        yield 'MySQL 8.0' => ['8.0.40', 'utf8mb4_0900_bin'];
        yield 'MariaDB' => ['11.4.0-MariaDB', 'utf8mb4_nopad_bin'];
    }

    #[DataProvider('servers')]
    public function testTheSubjectComparesByteForByteOnMySqlAndMariaDb(string $version, string $collation): void
    {
        $metadata = $this->manager(['driver' => 'pdo_mysql', 'serverVersion' => $version])->getClassMetadata(JournalEntry::class);

        self::assertSame(['charset' => 'utf8mb4', 'collation' => $collation], $metadata->getFieldMapping('subject')->options);
        self::assertNull($metadata->getFieldMapping('platform')->options);
    }

    public function testAnotherEntityOfTheManagerIsLeftAsItIs(): void
    {
        $other = new ClassMetadata(ArrayObject::class);
        $other->mapField(['fieldName' => 'subject', 'type' => 'string']);

        new ExactSubjectListener()->loadClassMetadata(new LoadClassMetadataEventArgs($other, $this->manager(['driver' => 'pdo_mysql', 'serverVersion' => '8.4.0'])));

        self::assertNull($other->getFieldMapping('subject')->options);
    }

    public function testTheOtherPlatformsKeepTheirMapping(): void
    {
        foreach ([['driver' => 'pdo_pgsql', 'serverVersion' => '17'], ['driver' => 'pdo_sqlite', 'memory' => true]] as $params) {
            self::assertNull($this->manager($params)->getClassMetadata(JournalEntry::class)->getFieldMapping('subject')->options);
        }
    }

    /**
     * @param array{driver: 'pdo_mysql'|'pdo_pgsql'|'pdo_sqlite', serverVersion?: string, memory?: bool} $params
     */
    private function manager(array $params): EntityManager
    {
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
        $config->enableNativeLazyObjects(true);

        $manager = new EntityManager(DriverManager::getConnection($params), $config);
        $manager->getEventManager()->addEventListener(Events::loadClassMetadata, new ExactSubjectListener());

        return $manager;
    }
}
