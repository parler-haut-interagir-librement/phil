<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Tests\Unit\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\CommercePosBundle\Domain\Model\CashierPin;
use Phil\CommercePosBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommercePosBundle\Infrastructure\Doctrine\DoctrinePosRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * On SQLite, under its `RTRIM` collation, which ignores trailing spaces as `utf8mb4_bin` does: `ann ` is another person
 * than `ann`.
 */
#[CoversClass(DoctrinePosRepository::class)]
final class CashierWithTrailingSpaceTest extends TestCase
{
    public function testATrailingSpaceNamesAnotherPerson(): void
    {
        $entityManager = $this->entityManager();
        $pin = CashierPin::of('ann', 'hash', new DateTimeImmutable('2026-12-01'));
        $entityManager->persist($pin);
        $entityManager->flush();

        $repository = new DoctrinePosRepository($entityManager);

        self::assertSame($pin, $repository->findCashierPin('ann'));
        self::assertNull($repository->findCashierPin('ann '));
        self::assertNull($repository->findCashierPin('nobody'));
    }

    private function entityManager(): EntityManager
    {
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 4).'/src/Domain/Model'], true);
        $config->enableNativeLazyObjects(true);

        $entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $config);
        $entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, new class {
            public function loadClassMetadata(LoadClassMetadataEventArgs $event): void
            {
                foreach (BinaryKeysListener::FIELDS[$event->getClassMetadata()->getName()] ?? [] as $field) {
                    $event->getClassMetadata()->getFieldMapping($field)->options = ['collation' => 'RTRIM'];
                }
            }
        });
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

        return $entityManager;
    }
}
