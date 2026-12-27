<?php

declare(strict_types=1);

namespace Phil\CommerceWholesaleBundle\Tests\Unit\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\CommerceWholesaleBundle\Domain\Model\CreditAccount;
use Phil\CommerceWholesaleBundle\Domain\Model\CustomerGroup;
use Phil\CommerceWholesaleBundle\Domain\Model\Membership;
use Phil\CommerceWholesaleBundle\Domain\Model\Receivable;
use Phil\CommerceWholesaleBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommerceWholesaleBundle\Infrastructure\Doctrine\DoctrineWholesaleRepository;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * On SQLite, under its `RTRIM` collation, which ignores trailing spaces as `utf8mb4_bin` does: `ann ` is another person
 * than `ann`.
 */
#[CoversClass(DoctrineWholesaleRepository::class)]
final class BuyerWithTrailingSpaceTest extends TestCase
{
    public function testATrailingSpaceNamesAnotherPerson(): void
    {
        $entityManager = $this->entityManager();
        $cad = Currency::of('CAD');
        $group = CustomerGroup::of('shops', 'Shops', $cad);
        $membership = Membership::of('ann', $group);
        $account = CreditAccount::open('ann', Money::of(100_000, $cad), 30);
        $receivable = Receivable::of($account, 'A-1', 'pay-1', Money::of(500, $cad), new DateTimeImmutable('2026-12-01'));

        foreach ([$group, $membership, $account, $receivable] as $entity) {
            $entityManager->persist($entity);
        }

        $entityManager->flush();
        $repository = new DoctrineWholesaleRepository($entityManager);

        self::assertSame($membership, $repository->membershipOf('ann'));
        self::assertNull($repository->membershipOf('ann '));
        self::assertNull($repository->membershipOf('nobody'));
        self::assertSame($account, $repository->findAccount('ann'));
        self::assertNull($repository->findAccount('ann '));
        self::assertNull($repository->findAccount('nobody'));
        self::assertSame([$receivable], $repository->receivablesOf('ann'));
        self::assertSame([], $repository->receivablesOf('ann '));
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
