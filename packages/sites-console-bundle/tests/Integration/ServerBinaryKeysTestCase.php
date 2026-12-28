<?php

declare(strict_types=1);

namespace Phil\SitesConsoleBundle\Tests\Integration;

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
use Phil\SitesConsoleBundle\Domain\Model\ConfigurationPush;
use Phil\SitesConsoleBundle\Domain\Model\JournalEntry;
use Phil\SitesConsoleBundle\Domain\Model\KeyRotation;
use Phil\SitesConsoleBundle\Domain\Model\Site;
use Phil\SitesConsoleBundle\Domain\Model\Snapshot;
use Phil\SitesConsoleBundle\Domain\Model\UpdatePlan;
use Phil\SitesConsoleBundle\Domain\Status\JournalAction;
use Phil\SitesConsoleBundle\Domain\ValueObject\AgentUrl;
use Phil\SitesConsoleBundle\Domain\ValueObject\Settings;
use Phil\SitesConsoleBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\SitesConsoleBundle\Infrastructure\Doctrine\DoctrineKeyRotationRepository;
use Phil\SitesConsoleBundle\Tests\Unit\Support\Keys;
use PHPUnit\Framework\TestCase;

/**
 * The tables of the version before on a real server, read from the environment, brought to the binary keys with their
 * rows kept: the actions of the accounts
 * `Ann`, `ann` and `ánn` stay apart, and so do two keys that differ by case.
 */
abstract class ServerBinaryKeysTestCase extends TestCase
{
    /** The field that names the account, by entity. */
    private const array ACTORS = [
        JournalEntry::class => 'actor',
        ConfigurationPush::class => 'createdBy',
        UpdatePlan::class => 'createdBy',
        KeyRotation::class => 'startedBy',
    ];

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
        $read = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table), ['phil_sites_console_journal', 'phil_sites_console_key_rotation', 'phil_sites_console_push', 'phil_sites_console_site', 'phil_sites_console_snapshot', 'phil_sites_console_update_plan']);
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

        $of = static fn (string $actor): array => array_map(static fn (string $class, string $field): int => $entityManager->getRepository($class)->count([$field => $actor]), array_keys(self::ACTORS), self::ACTORS);

        foreach (['ann', 'ánn'] as $actor) {
            self::assertSame([0, 0, 0, 0], $of($actor), $actor);
        }

        $next = Keys::next()->verifyingKey()->toBase64();
        $rotations = new DoctrineKeyRotationRepository($entityManager);
        self::assertInstanceOf(KeyRotation::class, $rotations->latestTo($next));
        self::assertNull($rotations->latestTo(strtolower($next)));

        $this->write($entityManager, 'ann');
        $entityManager->flush();
        $entityManager->clear();

        self::assertSame([[1, 1, 1, 1], [1, 1, 1, 1]], [$of('Ann'), $of('ann')]);

        foreach (self::ACTORS as $class => $field) {
            self::assertSame(1, $entityManager->createQuery(\sprintf('DELETE FROM %s x WHERE x.%s = :actor', $class, $field))->setParameter('actor', 'ann')->execute(), $class);
        }

        self::assertSame([[1, 1, 1, 1], [0, 0, 0, 0]], [$of('Ann'), $of('ann')]);
    }

    /**
     * Rows written by the version before.
     */
    private function populate(EntityManager $entityManager): void
    {
        $entityManager->persist(Site::register('shop', 'Shop', AgentUrl::fromString('https://shop.example/_sites-console'), Keys::site()->verifyingKey(), [], $this->at('2026-12-01')));
        $entityManager->persist(Snapshot::unreachable('shop', 'Timeout', $this->at('2026-12-01')));

        foreach (['Ann', 'bob', null] as $actor) {
            $this->write($entityManager, $actor);
        }

        $entityManager->flush();
        $entityManager->clear();
    }

    /**
     * One action of each kind by the account.
     */
    private function write(EntityManager $entityManager, ?string $actor): void
    {
        $at = $this->at('2026-12-01');
        $entityManager->persist(JournalEntry::record(JournalAction::PushCreated, $actor, 'shop', null, true, 'Pushed', $at));
        $entityManager->persist(ConfigurationPush::create(Settings::of(['locale' => 'fr']), ['shop'], $actor, $at));
        $entityManager->persist(UpdatePlan::plan('phil/url', '0.3.0', ['shop'], 1, $actor, $at));
        $entityManager->persist(KeyRotation::start(Keys::console()->verifyingKey(), Keys::next()->verifyingKey(), ['shop'], $actor, $at));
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
