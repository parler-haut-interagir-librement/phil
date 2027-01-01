<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\TableEditor;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\NewsletterBundle\Domain\Enum\DeliveryStatus;
use Phil\NewsletterBundle\Domain\Enum\MembershipStatus;
use Phil\NewsletterBundle\Domain\Enum\SendRunCounter;
use Phil\NewsletterBundle\Domain\Enum\SubscriberStatus;
use Phil\NewsletterBundle\Domain\Model\Campaign;
use Phil\NewsletterBundle\Domain\Model\Delivery;
use Phil\NewsletterBundle\Domain\Model\SendRun;
use Phil\NewsletterBundle\Domain\Model\Subscriber;
use Phil\NewsletterBundle\Domain\ValueObject\ConsentRecord;
use Phil\NewsletterBundle\Domain\ValueObject\Site;
use Phil\NewsletterBundle\Infrastructure\Dbal\NewsletterSchema;
use Phil\NewsletterBundle\Tests\Unit\Fixture\Newsletter;
use Phil\NewsletterBundle\Tests\Unit\Infrastructure\RepositoriesTestCase;

/**
 * Every promise of the repositories on a real server read from the environment: the inserts that leave a row alone in
 * that server's dialect, the upserts, the counts added in one statement.
 */
abstract class ServerRepositoriesTestCase extends RepositoriesTestCase
{
    private ?Connection $connection = null;

    abstract protected function variable(): string;

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
    }

    public function testTwoConnectionsCountEveryClick(): void
    {
        $other = new Newsletter($this->connect(false));
        $this->newsletter->engagement->countClick('c1', 0);
        $other->engagement->countClick('c1', 0);
        $other->connection->close();

        self::assertSame([0 => 2], $this->newsletter->engagement->clicks('c1'));
    }

    public function testAnInstallOfTheVersionBeforeIsMigratedWithItsRowsKept(): void
    {
        $connection = $this->newsletter->connection;

        foreach (NewsletterSchema::TABLES as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS '.$table);
        }

        $manager = $connection->createSchemaManager();
        $before = NewsletterSchema::configure($manager->introspectSchema(), $connection->getDatabasePlatform())->edit()
            ->dropTableByUnquotedName(NewsletterSchema::SEND_RUNS)
            ->modifyTableByUnquotedName(NewsletterSchema::CAMPAIGNS, static function (TableEditor $table): void {
                $table->dropColumnByUnquotedName('author')->dropColumnByUnquotedName('approved_by')->dropColumnByUnquotedName('approved_at')->dropColumnByUnquotedName('approved_layout');
            })
            ->dropTableByUnquotedName(NewsletterSchema::CAMPAIGN_EDITORS)
            ->modifyTableByUnquotedName(NewsletterSchema::MEMBERSHIPS, static function (TableEditor $table): void {
                $table->dropColumnByUnquotedName('pending_external_id');
            })
            ->modifyTableByUnquotedName(NewsletterSchema::DELIVERIES, static function (TableEditor $table): void {
                $table->dropIndexByUnquotedName(NewsletterSchema::DELIVERIES.'_i2')->dropColumnByUnquotedName('run_id');
                $table->dropIndexByUnquotedName(NewsletterSchema::DELIVERIES.'_i4')->dropColumnByUnquotedName('claimed_at');
            })
            ->modifyTableByUnquotedName(NewsletterSchema::CONSENTS, static function (TableEditor $table): void {
                $table->dropColumnByUnquotedName('list_name');
            })
            ->create();
        $manager->migrateSchema($before);
        $connection->insert(NewsletterSchema::CAMPAIGNS, ['id' => 'c1', 'site' => 'default', 'list_id' => 'l1', 'subject' => 'S', 'body' => 'B', 'preheader' => '', 'click_tracking' => 'aggregate', 'status' => 'sent']);
        $connection->insert(NewsletterSchema::DELIVERIES, ['id' => 'd1', 'subscriber_id' => 's1', 'campaign_id' => 'c1', 'status' => 'sent', 'attempts' => 1, 'created_at' => 1]);
        $connection->insert(NewsletterSchema::CONSENTS, ['id' => 'p1', 'site' => 'default', 'email_hash' => hash_hmac('sha256', "default\0ada@example.com", Newsletter::KEY), 'list_id' => 'l1', 'act' => 'given', 'source' => 'form', 'recorded_at' => 1]);
        $connection->insert(NewsletterSchema::MEMBERSHIPS, ['subscriber_id' => 's1', 'list_id' => 'l1', 'status' => 'pending', 'changed_at' => 1]);

        $manager->migrateSchema(NewsletterSchema::configure($manager->introspectSchema(), $connection->getDatabasePlatform()));

        $migrated = new Newsletter($connection, false);
        self::assertSame([null, null], [$migrated->campaigns->get('c1')?->author, $migrated->campaigns->get('c1')?->approval]);
        self::assertSame([MembershipStatus::Pending, null], [$migrated->subscribers->membership('s1', 'l1')?->status, $migrated->subscribers->membership('s1', 'l1')?->pendingExternalId]);
        self::assertSame([null], array_map(static fn (ConsentRecord $record): ?string => $record->listName, $migrated->consents->history(Site::default(), 'ada@example.com')));
        $delivery = $migrated->deliveries->get('d1');
        self::assertInstanceOf(Delivery::class, $delivery);
        self::assertSame([DeliveryStatus::Sent, null], [$delivery->status, $delivery->runId]);
        self::assertTrue($migrated->runs->create(new SendRun(SendRun::idFor('c1', 1), 'c1', 1, new DateTimeImmutable('@1800000000'))));
        self::assertTrue($manager->introspectSchema()->getTable(NewsletterSchema::DELIVERIES)->hasIndex(NewsletterSchema::DELIVERIES.'_i2'));
        $after = $manager->introspectSchema();
        self::assertSame([], $connection->getDatabasePlatform()->getAlterSchemaSQL($manager->createComparator()->compareSchemas($after, NewsletterSchema::configure($after, $connection->getDatabasePlatform()))));
    }

    /**
     * The runs of version 0.8 kept neither their profile nor their layout: the columns are added, and the rows keep none.
     */
    public function testTheRunsOfTheVersionBeforeAreMigrated(): void
    {
        $connection = $this->newsletter->connection;
        $connection->executeStatement('DROP TABLE '.NewsletterSchema::SOFT_BOUNCES);

        foreach (['sender_profile', 'layout', 'asked_at'] as $column) {
            $connection->executeStatement(\sprintf('ALTER TABLE %s DROP COLUMN %s', NewsletterSchema::SEND_RUNS, $column));
        }

        $row = ['id' => 'r1', 'campaign_id' => 'c1', 'run_number' => 1, 'status' => 'completed', 'started_at' => 1800000000];

        foreach (['queued', 'sent', 'failed', 'skipped', 'bounced', 'complained', 'base_sent', 'base_failed', 'base_bounced', 'base_complained'] as $count) {
            $row[$count] = 3;
        }

        $connection->insert(NewsletterSchema::SEND_RUNS, $row);

        $manager = $connection->createSchemaManager();
        $manager->migrateSchema(NewsletterSchema::configure($manager->introspectSchema(), $connection->getDatabasePlatform()));

        $run = $this->newsletter->runs->get('r1');
        self::assertInstanceOf(SendRun::class, $run);
        self::assertNull($run->senderProfile);
        self::assertNull($this->newsletter->runs->layout('r1'));
        self::assertSame(3, $run->count(SendRunCounter::Sent));

        $this->newsletter->list(profile: 'promo');
        $this->newsletter->campaigns->save(new Campaign('c1', Site::default(), 'list-news-default', 'Hello', 'Hi'));
        self::assertSame(1, preg_match('/```sql\n(UPDATE .+?);\n```/s', (string) file_get_contents(\dirname(__DIR__, 2).'/doc/storage.md'), $documented));
        $connection->executeStatement($documented[1]);
        self::assertSame('promo', $this->newsletter->runs->get('r1')?->senderProfile);
        self::assertNull($this->newsletter->subscribers->countSoftBounce('nobody', 'delivery:d1'));
    }

    public function testTwoConnectionsCountANoticeOnce(): void
    {
        $at = new DateTimeImmutable('@1800000000');
        $this->newsletter->subscribers->save(new Subscriber('s1', Site::default(), 'ada@example.com', null, SubscriberStatus::Active, $at));
        $other = new Newsletter($this->connect(false), false);

        self::assertSame([1, null, 2], [$this->newsletter->subscribers->countSoftBounce('s1', 'event:e'), $other->subscribers->countSoftBounce('s1', 'event:e'), $other->subscribers->countSoftBounce('s1', 'event:f')]);
        $other->connection->close();
    }

    #[Override]
    protected function newsletter(): Newsletter
    {
        $connection = $this->connection ??= $this->connect(true);

        return new Newsletter($connection);
    }

    private function connect(bool $reset): Connection
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));

        if ($reset) {
            foreach (NewsletterSchema::TABLES as $table) {
                $connection->executeStatement('DROP TABLE IF EXISTS '.$table);
            }
        }

        return $connection;
    }
}
