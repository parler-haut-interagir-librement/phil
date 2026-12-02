<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\ProfilesBundle\Domain\Contract\ProfileRepositoryInterface;
use Phil\ProfilesBundle\Domain\Model\DisplayNameChange;
use Phil\ProfilesBundle\Domain\Model\Profile;
use Phil\ProfilesBundle\Domain\Model\ProfileField;
use Phil\ProfilesBundle\Infrastructure\Doctrine\DoctrineProfileRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DoctrineProfileRepository::class)]
final class DoctrineRepositoryTest extends RepositoryContract
{
    private EntityManager $entityManager;

    #[Override]
    protected function setUp(): void
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration);
        new SchemaTool($this->entityManager)->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());
    }

    #[Override]
    protected function store(): ProfileRepositoryInterface
    {
        return new DoctrineProfileRepository($this->entityManager);
    }

    #[Override]
    protected function refresh(): void
    {
        $this->entityManager->clear();
    }

    public function testTheTables(): void
    {
        self::assertSame(
            ['phil_profiles_profile', 'phil_profiles_field', 'phil_profiles_name_change'],
            array_map(fn (string $class): string => $this->entityManager->getClassMetadata($class)->getTableName(), [Profile::class, ProfileField::class, DisplayNameChange::class]),
        );
    }

    public function testThePruningDeletesAThousandRowsAtATime(): void
    {
        $store = $this->store();
        $at = new DateTimeImmutable('2026-12-02 10:00:00');

        foreach (range(1, 1003) as $number) {
            $store->addNameChange(new DisplayNameChange(\sprintf('01JKPXFX%018d', $number), 'ana', 'A'.$number, $at), 5000);
        }

        self::assertCount(1003, $store->nameChanges('ana', 5000));

        $store->addNameChange(new DisplayNameChange(\sprintf('01JKPXFX%018d', 1004), 'ana', 'A1004', $at), 1);

        self::assertCount(4, $store->nameChanges('ana', 5000));
    }
}
