<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\ProfilesBundle\Domain\Enum\Audience;
use Phil\ProfilesBundle\Domain\Model\DisplayNameChange;
use Phil\ProfilesBundle\Domain\Model\Profile;
use Phil\ProfilesBundle\Domain\Model\ProfileField;
use Phil\ProfilesBundle\Domain\ValueObject\FieldDefinition;
use Phil\ProfilesBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\ProfilesBundle\Infrastructure\Doctrine\DoctrineProfileRepository;
use PHPUnit\Framework\TestCase;

/**
 * The tables of the version before on a real server, read from the environment, brought to the binary keys with their
 * rows kept: the profiles, the fields and the former names of `Ann`, `ann`, `ánn` and `Ann` followed by a space stay
 * apart.
 */
abstract class ServerBinaryKeysTestCase extends TestCase
{
    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    public function testAnInstallOfTheVersionBeforeIsMigratedWithItsRowsKept(): void
    {
        $before = $this->entityManager();
        $this->createTables($before);
        $this->populate($before);

        $connection = $before->getConnection();
        $read = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table), ['phil_profiles_field', 'phil_profiles_name_change', 'phil_profiles_profile']);
        $rows = $read();
        self::assertNotContains([], $rows);

        $entityManager = $this->entityManager(new BinaryKeysListener());
        $manager = $connection->createSchemaManager();

        foreach ($this->schema($entityManager)->getTables() as $table) {
            $name = $table->getObjectName()->getUnqualifiedName()->getValue();
            $manager->alterTable($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table));
            self::assertTrue($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table)->isEmpty(), $name);
        }

        self::assertEqualsCanonicalizing($rows, $read());

        $profiles = new DoctrineProfileRepository($entityManager);
        $at = $this->at('2026-12-02');

        foreach (['ann', 'ánn', 'Ann '] as $member) {
            self::assertNull($profiles->find($member), $member);
            self::assertNull($profiles->markVerified($member, [], $at), $member);
            self::assertNull($profiles->field($member, 'city'), $member);
            self::assertSame([[], []], [$profiles->fields($member), $profiles->nameChanges($member, 10)], $member);
            $profiles->remove($member);
        }

        $ann = new Profile('ann', 'Other Ann', $at, Audience::Public);
        $ann->list(true, $at);

        $profiles->save($ann);
        $profiles->saveField(new ProfileField('ann', $this->city(), "Que\u{0301}bec", Audience::Public));
        $profiles->addNameChange(new DisplayNameChange('01JKA00000000000000000000C', 'ann', 'Annie', $at), 1);

        $entityManager->clear();

        self::assertSame(['Ann', 'Other Ann'], [$profiles->find('Ann')?->displayName(), $profiles->find('ann')?->displayName()]);
        self::assertSame(['Ann', 'bob'], array_map(static fn (Profile $profile): string => $profile->member(), $profiles->directory([Audience::Public], ['city' => 'gatineau'], 10, 0)));
        self::assertSame(['ann'], array_map(static fn (Profile $profile): string => $profile->member(), $profiles->directory([Audience::Public], ['city' => 'québec'], 10, 0)));
        self::assertSame(['Gatineau'], array_map(static fn (ProfileField $field): string => $field->value(), $profiles->fields('Ann')));
        self::assertSame(['Anna'], array_map(static fn (DisplayNameChange $change): string => $change->previous(), $profiles->nameChanges('Ann', 10)));

        $profiles->remove('ann');
        $entityManager->clear();

        self::assertNull($profiles->find('ann'));
        self::assertSame(['Ann', 1, 1], [$profiles->find('Ann')?->displayName(), \count($profiles->fields('Ann')), \count($profiles->nameChanges('Ann', 10))]);
    }

    protected function city(): FieldDefinition
    {
        return new FieldDefinition('city', filterable: true);
    }

    /**
     * The rows of `Ann` and of `bob`, written by the version before.
     */
    private function populate(EntityManager $entityManager): void
    {
        $at = $this->at('2026-12-01');

        foreach (['Ann' => '01JKA00000000000000000000A', 'bob' => '01JKA00000000000000000000B'] as $member => $id) {
            $profile = new Profile($member, ucfirst($member), $at, Audience::Public);
            $profile->list(true, $at);
            $entityManager->persist($profile);
            $entityManager->persist(new ProfileField($member, $this->city(), 'Gatineau', Audience::Public));
            $entityManager->persist(new DisplayNameChange($id, $member, 'Anna', $at));
        }

        $entityManager->flush();
        $entityManager->clear();
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    /**
     * Without the listener, the mapping is that of the version before, whose keys kept the default collation.
     */
    protected function entityManager(?BinaryKeysListener $listener = null): EntityManager
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $this->connection ??= DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2).'/src/Domain/Model'], true);
        $config->enableNativeLazyObjects(true);

        $entityManager = new EntityManager($this->connection, $config);

        if ($listener instanceof BinaryKeysListener) {
            $entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, $listener);
        }

        return $entityManager;
    }

    protected function createTables(EntityManager $entityManager): void
    {
        $tool = new SchemaTool($entityManager);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }

    private function schema(EntityManager $entityManager): Schema
    {
        return new SchemaTool($entityManager)->getSchemaFromMetadata($entityManager->getMetadataFactory()->getAllMetadata());
    }

    protected function at(string $day): DateTimeImmutable
    {
        return new DateTimeImmutable($day.' 10:00:00 UTC');
    }
}
