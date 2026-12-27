<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\NewsletterBundle\Domain\Enum\SubscriberStatus;
use Phil\NewsletterBundle\Domain\Model\Subscriber;
use Phil\NewsletterBundle\Domain\ValueObject\Site;
use Phil\NewsletterBundle\Infrastructure\Dbal\DbalSubscriberRepository;
use Phil\NewsletterBundle\Infrastructure\Dbal\NewsletterSchema;
use Phil\NewsletterBundle\Infrastructure\Dbal\NewsletterSchemaListener;
use PHPUnit\Framework\TestCase;

/**
 * The tables on a real server read from the environment: the address keys `muller@example.com`, `müller@example.com` and `mullér@example.com` of one site are three subscribers.
 */
abstract class ServerNewsletterSchemaCollationTestCase extends TestCase
{
    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    public function testKeysThatDifferByCaseOrAccentAreKeptApart(): void
    {
        $connection = $this->connection();

        foreach ([
            ['id' => bin2hex(random_bytes(18)), 'site' => 'acme', 'email' => 'someone@example.com', 'status' => 'active', 'created_at' => 1, 'soft_bounces' => 0, 'email_key' => 'muller@example.com'],
            ['id' => bin2hex(random_bytes(18)), 'site' => 'acme', 'email' => 'someone@example.com', 'status' => 'active', 'created_at' => 1, 'soft_bounces' => 0, 'email_key' => 'müller@example.com'],
            ['id' => bin2hex(random_bytes(18)), 'site' => 'acme', 'email' => 'someone@example.com', 'status' => 'active', 'created_at' => 1, 'soft_bounces' => 0, 'email_key' => 'mullér@example.com'],
        ] as $row) {
            $connection->insert(NewsletterSchema::SUBSCRIBERS, $row);
        }

        foreach (['muller@example.com', 'müller@example.com', 'mullér@example.com'] as $value) {
            self::assertSame([$value], $connection->fetchFirstColumn('SELECT email_key FROM '.NewsletterSchema::SUBSCRIBERS.' WHERE email_key = ?', [$value]), $value);
        }
    }

    /**
     * A constraint would be read back as an index the bundle does not declare, and dropped by the next migration.
     */
    public function testTheNextMigrationHasNothingToDo(): void
    {
        $connection = $this->connection();
        $manager = $connection->createSchemaManager();

        foreach (NewsletterSchema::configure(Schema::editor()->create(), $connection->getDatabasePlatform())->getTables() as $table) {
            $name = $table->getObjectName()->getUnqualifiedName()->getValue();
            self::assertSame([], $connection->getDatabasePlatform()->getAlterTableSQL($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table)), $name);
        }
    }

    /**
     * The listener of the version before gave no platform, so that its tables folded case and accents on MySQL.
     */
    public function testAnInstallOfTheVersionBeforeIsMigratedWithItsRowsKept(): void
    {
        $connection = $this->connection();
        $manager = $connection->createSchemaManager();

        foreach (NewsletterSchema::configure(Schema::editor()->create())->getTables() as $table) {
            $manager->dropTable($table->getObjectName()->toString());
            $manager->createTable($table);
        }

        $site = Site::of('acme');
        $at = new DateTimeImmutable('2026-12-01 10:00:00 UTC');
        $subscribers = new DbalSubscriberRepository($connection);
        $subscribers->save(new Subscriber('s-1', $site, 'müller@example.com', '42', SubscriberStatus::Active, $at));
        $subscribers->save(new Subscriber('s-2', $site, 'ada@example.com', 'ada', SubscriberStatus::Active, $at));

        $rows = $connection->fetchAllAssociative('SELECT * FROM '.NewsletterSchema::SUBSCRIBERS);
        self::assertCount(2, $rows);

        $entityManager = self::createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);
        $event = new GenerateSchemaEventArgs($entityManager, Schema::editor()->create());
        new NewsletterSchemaListener($connection)->postGenerateSchema($event);

        foreach ($event->getSchema()->getTables() as $table) {
            $name = $table->getObjectName()->getUnqualifiedName()->getValue();
            $manager->alterTable($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table));
            self::assertTrue($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table)->isEmpty(), $name);
        }

        self::assertEqualsCanonicalizing($rows, $connection->fetchAllAssociative('SELECT * FROM '.NewsletterSchema::SUBSCRIBERS));

        $subscribers->save(new Subscriber('s-3', $site, 'muller@example.com', '42 ', SubscriberStatus::Active, $at));
        $subscribers->save(new Subscriber('s-4', $site, 'adà@example.com', 'Ada', SubscriberStatus::Active, $at));

        foreach (['müller@example.com' => 's-1', 'ada@example.com' => 's-2', 'muller@example.com' => 's-3', 'adà@example.com' => 's-4'] as $email => $id) {
            self::assertSame($id, $subscribers->byEmail($site, $email)?->id, $email);
        }

        foreach ([['42', 's-1'], ['ada', 's-2'], ['42 ', 's-3'], ['Ada', 's-4']] as [$externalId, $id]) {
            self::assertSame($id, $subscribers->byExternalId($site, $externalId)?->id, $externalId);
            self::assertSame([$id], array_map(static fn (Subscriber $subscriber): string => $subscriber->id, $subscribers->withExternalId($externalId)), $externalId);
        }

        foreach ([['s-1', '42'], ['s-3', '42 ']] as [$id, $externalId]) {
            $connection->insert(NewsletterSchema::MEMBERSHIPS, ['subscriber_id' => $id, 'list_id' => 'l-1', 'status' => 'pending', 'changed_at' => 1, 'pending_external_id' => $externalId]);
        }

        $subscribers->forgetPendingExternalId('42 ');
        self::assertSame(['42', null], $connection->fetchFirstColumn('SELECT pending_external_id FROM '.NewsletterSchema::MEMBERSHIPS.' ORDER BY subscriber_id'));
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    /**
     * The package's tables, created afresh: only those, since the server is shared with the tests of other packages.
     */
    protected function connection(): Connection
    {
        if ($this->connection instanceof Connection) {
            return $this->connection;
        }

        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $this->connection = $connection;
        $schema = NewsletterSchema::configure(Schema::editor()->create(), $connection->getDatabasePlatform());

        foreach ($schema->getTables() as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS '.$table->getObjectName()->toString());
        }

        $manager = $connection->createSchemaManager();

        foreach ($schema->getTables() as $table) {
            $manager->createTable($table);
        }

        return $connection;
    }
}
