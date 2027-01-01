<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\ProfilesBundle\Application\LinkVerifier;
use Phil\ProfilesBundle\Application\Profiles;
use Phil\ProfilesBundle\Domain\Contract\ProfileRepositoryInterface;
use Phil\ProfilesBundle\Domain\Enum\Audience;
use Phil\ProfilesBundle\Domain\Event\ProfileErased;
use Phil\ProfilesBundle\Domain\Model\DisplayNameChange;
use Phil\ProfilesBundle\Domain\Model\Profile;
use Phil\ProfilesBundle\Domain\Model\ProfileField;
use Phil\ProfilesBundle\Domain\ValueObject\FieldDefinition;
use Phil\ProfilesBundle\Domain\ValueObject\FieldDefinitions;
use Phil\ProfilesBundle\Infrastructure\Doctrine\DoctrineProfileRepository;
use Phil\ProfilesBundle\Tests\Unit\Fixture\FakeChecker;
use Phil\ProfilesBundle\Tests\Unit\Fixture\RecordingDispatcher;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Symfony\Component\Clock\MockClock;

#[CoversClass(DoctrineProfileRepository::class)]
#[UsesClass(LinkVerifier::class)]
#[UsesClass(Profiles::class)]
#[UsesClass(FieldDefinitions::class)]
#[UsesClass(ProfileErased::class)]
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

    public function testAVerificationDoesNotBringBackALinkRemovedByAnotherProcess(): void
    {
        $this->savedWithLinks(['https://blog.example/', 'https://old.example/']);
        $connection = $this->entityManager->getConnection();
        $back = '<a rel="me" href="https://site.example/members/ana">Me</a>';
        $checker = new FakeChecker(
            ['https://blog.example/' => $back, 'https://old.example/' => $back],
            static function (Url $page) use ($connection): void {
                if ('https://old.example/' === $page->toString()) {
                    $connection->update('phil_profiles_profile', ['links' => '[{"url":"https://blog.example/","verified_at":null}]'], ['member' => 'ana']);
                }
            },
        );
        $verifier = new LinkVerifier($this->store(), $checker, new MockClock('2026-12-02 12:00:00+00:00'));

        self::assertSame(['https://blog.example/'], $verifier->verify('ana', Url::fromString('https://site.example/members/ana')));
        $this->refresh();
        $links = $this->store()->find('ana')?->links() ?? [];
        self::assertSame(['https://blog.example/'], array_column($links, 'url'));
        self::assertNotNull($links[0]['verified_at']);
    }

    public function testTheMarksAreWrittenOnTheStoredLinks(): void
    {
        $this->savedWithLinks(['https://blog.example/', 'https://old.example/']);
        $stale = $this->store()->find('ana');
        $this->entityManager->getConnection()->update('phil_profiles_profile', ['links' => '[{"url":"https://new.example/","verified_at":null},{"url":"https://blog.example/","verified_at":null}]'], ['member' => 'ana']);

        $profile = $this->store()->markVerified('ana', ['https://blog.example/', 'https://old.example/'], new DateTimeImmutable('2026-12-02 12:00:00+00:00'));

        self::assertNotSame($stale, $profile);
        self::assertSame(['https://new.example/', 'https://blog.example/'], array_column($profile?->links() ?? [], 'url'));
        $this->refresh();
        $links = $this->store()->find('ana')?->links() ?? [];
        self::assertSame(['https://new.example/', 'https://blog.example/'], array_column($links, 'url'));
        self::assertSame([null, '2026-12-02T12:00:00+00:00'], array_map(static fn (?DateTimeImmutable $at): ?string => $at?->format(\DATE_ATOM), array_column($links, 'verified_at')));
    }

    public function testNoMarksOnAProfileErasedByAnotherProcess(): void
    {
        $this->savedWithLinks(['https://blog.example/']);
        $this->store()->find('ana');
        $this->entityManager->getConnection()->delete('phil_profiles_profile', ['member' => 'ana']);

        self::assertNull($this->store()->markVerified('ana', ['https://blog.example/'], new DateTimeImmutable()));
        self::assertNull($this->store()->markVerified('bo', [], new DateTimeImmutable()));
        $this->refresh();
        self::assertNull($this->store()->find('ana'));
    }

    public function testAnErasureThatFailsHalfwayLeavesTheProfileWhole(): void
    {
        $connection = $this->entityManager->getConnection();
        $at = new DateTimeImmutable('2026-12-02 10:00:00');
        $this->savedWithLinks([]);
        $this->store()->saveField(new ProfileField('ana', new FieldDefinition('city'), 'Laval', Audience::Members));
        $this->store()->addNameChange(new DisplayNameChange('01JKPXFX000000000000000001', 'ana', 'A', $at), 10);
        $connection->executeStatement('ALTER TABLE phil_profiles_name_change RENAME TO away');

        try {
            $this->store()->remove('ana');
            self::fail('The names left were removed without their table.');
        } catch (TableNotFoundException) {
        }

        self::assertSame([1, 1], [$connection->fetchOne('SELECT COUNT(*) FROM phil_profiles_profile'), $connection->fetchOne('SELECT COUNT(*) FROM phil_profiles_field')]);

        $connection->executeStatement('ALTER TABLE away RENAME TO phil_profiles_name_change');
        $events = new RecordingDispatcher();
        $repository = new DoctrineProfileRepository(new EntityManager($connection, $this->entityManager->getConfiguration()));
        new Profiles($repository, new FieldDefinitions([]), new MockClock(), $events)->erase('ana');

        self::assertEquals([new ProfileErased('ana')], $events->all());
        self::assertSame([0, 0, 0], array_map(static fn (string $table): mixed => $connection->fetchOne('SELECT COUNT(*) FROM '.$table), ['phil_profiles_profile', 'phil_profiles_field', 'phil_profiles_name_change']));
    }

    /**
     * @param list<string> $links
     */
    private function savedWithLinks(array $links): void
    {
        $profile = new Profile('ana', 'Ana', new DateTimeImmutable('2026-12-02 10:00:00'), Audience::Public);
        $profile->changeLinks($links, Audience::Public, new DateTimeImmutable('2026-12-02 11:00:00'));
        $this->store()->save($profile);
    }
}
