<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Tests\Unit\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\CommerceStoredValueBundle\Domain\Model\Instrument;
use Phil\CommerceStoredValueBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommerceStoredValueBundle\Infrastructure\Doctrine\DoctrineStoredValueRepository;
use Phil\Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * On SQLite, under its `RTRIM` collation, which ignores trailing spaces as `utf8mb4_bin` does: `ann ` is another person
 * than `ann`.
 */
#[CoversClass(DoctrineStoredValueRepository::class)]
final class HolderWithTrailingSpaceTest extends TestCase
{
    public function testATrailingSpaceNamesAnotherPerson(): void
    {
        $entityManager = $this->entityManager();
        $credit = Instrument::storeCredit('ann', Currency::of('CAD'), new DateTimeImmutable('2026-12-01'));
        $entityManager->persist(Instrument::storeCredit('zoe', Currency::of('CAD'), new DateTimeImmutable('2026-12-01')));
        $entityManager->persist(Instrument::storeCredit('ann ', Currency::of('AUD'), new DateTimeImmutable('2026-12-01')));
        $entityManager->persist(Instrument::storeCredit('ann', Currency::of('USD'), new DateTimeImmutable('2026-12-01')));
        $entityManager->flush();
        $entityManager->persist($credit);
        $entityManager->flush();

        $repository = new DoctrineStoredValueRepository($entityManager);

        self::assertSame($credit, $repository->findStoreCredit('ann', 'CAD'));
        self::assertNull($repository->findStoreCredit('ann ', 'CAD'));
        self::assertNull($repository->findStoreCredit('nobody', 'CAD'));
        self::assertSame(['CAD', 'USD'], array_map(static fn (Instrument $found): string => $found->balance->currency->code, $repository->storeCreditsOf('ann')));

        $repository->eraseHolder('ann ');
        self::assertSame('ann', $credit->holder);
        self::assertSame([], $repository->storeCreditsOf('ann '));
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
