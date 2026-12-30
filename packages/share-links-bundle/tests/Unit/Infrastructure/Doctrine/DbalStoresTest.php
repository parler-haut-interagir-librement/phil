<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Tests\Unit\Infrastructure\Doctrine;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use PDO;
use Phil\ShareLinks\Exception\InvalidShareLink;
use Phil\ShareLinks\SharedResource;
use Phil\ShareLinks\ShareLink;
use Phil\ShareLinks\ShareLinks;
use Phil\ShareLinks\TokenHasher;
use Phil\ShareLinks\Visitor;
use Phil\ShareLinksBundle\Application\Subscription\Subscription;
use Phil\ShareLinksBundle\Application\Subscription\SubscriptionStatus;
use Phil\ShareLinksBundle\Infrastructure\Doctrine\DbalDailySalts;
use Phil\ShareLinksBundle\Infrastructure\Doctrine\DbalShareLinkStore;
use Phil\ShareLinksBundle\Infrastructure\Doctrine\DbalSubscriptionStore;
use Phil\ShareLinksBundle\Infrastructure\Doctrine\DbalVisitStore;
use Phil\ShareLinksBundle\Infrastructure\Doctrine\ShareLinksSchemaListener;
use Phil\ShareLinksBundle\Infrastructure\Doctrine\ShareLinkTables;
use Phil\ShareLinksBundle\Tests\Unit\Fixture\RacingConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShareLinkTables::class)]
#[CoversClass(DbalShareLinkStore::class)]
#[CoversClass(DbalVisitStore::class)]
#[CoversClass(DbalDailySalts::class)]
#[CoversClass(ShareLinksSchemaListener::class)]
#[CoversClass(DbalSubscriptionStore::class)]
final class DbalStoresTest extends TestCase
{
    private Connection $connection;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (ShareLinkTables::configure(Schema::editor()->create(), $this->connection->getDatabasePlatform())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }
    }

    public function testALinkIsKeptWithEachOfItsValues(): void
    {
        $store = new DbalShareLinkStore($this->connection);
        $link = new ShareLink(
            'l-1',
            'Press, «morning» daily',
            new SharedResource('document', '42'),
            true,
            str_repeat('a', 64),
            'owner',
            new DateTimeImmutable('2026-12-16 05:00:00.25', new DateTimeZone('America/Toronto')),
            new DateTimeImmutable('2027-01-15 10:00:00', new DateTimeZone('UTC')),
            '$2y$04$hash',
            10,
            new DateTimeImmutable('2026-12-17 10:00:00', new DateTimeZone('UTC')),
            new DateTimeImmutable('2026-12-18 10:00:00', new DateTimeZone('UTC')),
            'admin',
        );

        $store->save($link);

        self::assertEquals($link->createdAt, $store->get('l-1')?->createdAt);
        self::assertEquals($link, $store->get('l-1'));
        self::assertEquals($link, $store->findByTokenHash(str_repeat('a', 64)));
        self::assertSame('2026-12-16T10:00:00.250000Z', $this->connection->fetchOne('SELECT created_at FROM phil_share_links'));
    }

    public function testALinkWithoutItsOptionsIsKept(): void
    {
        $store = new DbalShareLinkStore($this->connection);
        $link = $this->link('l-1', 'document', '42', 'h1');

        $store->save($link);

        self::assertEquals($link, $store->get('l-1'));
        self::assertSame(0, $this->connection->fetchOne('SELECT includes_descendants FROM phil_share_links'));
        self::assertNull($store->get('l-2'));
        self::assertNull($store->findByTokenHash('h2'));
    }

    public function testSavingALinkAgainReplacesIt(): void
    {
        $store = new DbalShareLinkStore($this->connection);
        $link = $this->link('l-1', 'document', '42', 'h1');
        $store->save($link);

        $store->save($link->revoked('admin', new DateTimeImmutable('2026-12-17 10:00:00', new DateTimeZone('UTC'))));

        self::assertSame('admin', $store->get('l-1')?->revokedBy);
        self::assertEquals(1, $this->connection->fetchOne('SELECT COUNT(*) FROM phil_share_links'));
    }

    public function testARenewedPasswordHashKeepsARevocationMadeMeanwhile(): void
    {
        $store = new DbalShareLinkStore($this->connection);
        $link = $this->link('l-1', 'document', '42', 'h1')->withPasswordHash('old');
        $other = $this->link('l-2', 'document', '42', 'h2')->withPasswordHash('old');
        $revoked = $link->revoked('admin', new DateTimeImmutable('2026-12-17 10:00:00', new DateTimeZone('UTC')));
        $store->save($revoked);
        $store->save($other);

        self::assertTrue($store->renewPasswordHash('l-1', 'old', 'new'));

        self::assertEquals($revoked->withPasswordHash('new'), $store->get('l-1'));
        self::assertEquals($other, $store->get('l-2'));
    }

    public function testAPasswordHashChangedMeanwhileIsNotRenewed(): void
    {
        $store = new DbalShareLinkStore($this->connection);
        $store->save($this->link('l-1', 'document', '42', 'h1')->withPasswordHash('changed'));

        self::assertFalse($store->renewPasswordHash('l-1', 'old', 'new'));
        self::assertSame('changed', $store->get('l-1')?->passwordHash);
    }

    public function testAnAlertAndARevocationAreEachWrittenOnce(): void
    {
        $store = new DbalShareLinkStore($this->connection);
        $link = $this->link('l-1', 'document', '42', 'h1');
        $other = $this->link('l-2', 'document', '42', 'h2');
        $store->save($link);
        $store->save($other);

        $at = new DateTimeImmutable('2026-12-17 10:00:00', new DateTimeZone('UTC'));
        $later = $at->add(new DateInterval('PT1H'));

        self::assertTrue($store->markAlerted('l-1', $at));
        self::assertFalse($store->markAlerted('l-1', $later));
        self::assertTrue($store->markRevoked('l-1', 'owner', $at));
        self::assertFalse($store->markRevoked('l-1', 'admin', $later));
        self::assertEquals($link->alerted($at)->revoked('owner', $at), $store->get('l-1'));
        self::assertEquals($other, $store->get('l-2'));

        self::assertTrue($store->markRevoked('l-2', 'owner', $at));
        self::assertFalse($store->markAlerted('l-2', $later));
        self::assertEquals($other->revoked('owner', $at), $store->get('l-2'));

        self::assertFalse($store->markAlerted('l-3', $at));
        self::assertFalse($store->markRevoked('l-3', 'owner', $at));
    }

    public function testTheLinksOfAResourceComeOldestFirst(): void
    {
        $store = new DbalShareLinkStore($this->connection);
        $store->save($this->link('l-2', 'document', '42', 'h2', '2026-12-16 11:00:00'));
        $store->save($this->link('l-1', 'document', '42', 'h1', '2026-12-16 10:00:00'));
        $store->save($this->link('l-3', 'document', '43', 'h3'));
        $store->save($this->link('l-4', 'page', '42', 'h4'));
        $store->save($this->link('l-0', 'document', '42', 'h0', '2026-12-16 11:00:00'));

        self::assertSame(['l-1', 'l-0', 'l-2'], array_map(static fn (ShareLink $link): string => $link->id, $store->forResource(new SharedResource('document', '42'))));
        self::assertSame([], $store->forResource(new SharedResource('document', '44')));
    }

    public function testADateTheStoreCannotReadIsRefused(): void
    {
        $store = new DbalShareLinkStore($this->connection);
        $store->save($this->link('l-1', 'document', '42', 'h1'));

        $this->connection->executeStatement("UPDATE phil_share_links SET created_at = 'yesterday'");

        $this->expectException(InvalidShareLink::class);
        $this->expectExceptionMessageIsOrContains('"yesterday" is not a date of a link');

        $store->get('l-1');
    }

    public function testAColumnThatIsNotTextIsRefused(): void
    {
        $store = new DbalShareLinkStore($this->connection);
        $store->save($this->link('l-1', 'document', '42', 'h1'));
        // A table changed outside the migrations, whose column may hold nothing.
        $this->connection->executeStatement('ALTER TABLE phil_share_links RENAME TO kept');
        $this->connection->executeStatement('CREATE TABLE phil_share_links AS SELECT * FROM kept');
        $this->connection->executeStatement('UPDATE phil_share_links SET created_by = NULL');

        $this->expectException(InvalidShareLink::class);
        $this->expectExceptionMessageIsOrContains('the column created_by of a link is not text');

        $store->get('l-1');
    }

    public function testTheVisitsAreCountedInTotalAndByVisitorOfTheDay(): void
    {
        $visits = new DbalVisitStore($this->connection);
        $visits->record('l-1', '2026-12-16', 'f1');
        $visits->record('l-1', '2026-12-16', 'f1');
        $visits->record('l-1', '2026-12-16', 'f2');
        $visits->record('l-1', '2026-12-17', 'f1');
        $visits->record('l-2', '2026-12-16', 'f1');

        $count = $visits->count('l-1');

        self::assertSame(4, $count->total);
        self::assertSame(3, $count->unique);
        self::assertSame(0, $visits->count('l-3')->total);
        self::assertSame(0, $visits->count('l-3')->unique);
        self::assertEquals(2, $this->connection->fetchOne("SELECT openings FROM phil_share_link_visits WHERE link_id = 'l-1' AND day = '2026-12-16' AND fingerprint = 'f1'"));
    }

    public function testAVisitRecordedMeanwhileByAnotherServerStillCounts(): void
    {
        $connection = $this->racing();
        $connection->insertFirst(ShareLinkTables::VISITS, ['link_id' => 'l-1', 'day' => '2026-12-16', 'fingerprint' => 'f1', 'openings' => 1]);

        $visits = new DbalVisitStore($connection);

        $visits->record('l-1', '2026-12-16', 'f1');

        self::assertSame(2, $visits->count('l-1')->total);
        self::assertSame(1, $visits->count('l-1')->unique);
    }

    public function testTheSaltOfADayIsDrawnOnceAndThePastOnesAreDeleted(): void
    {
        $salts = new DbalDailySalts($this->connection);
        $this->connection->insert('phil_share_link_salts', ['day' => '2026-12-15', 'salt' => 'drawn']);
        $this->connection->insert('phil_share_link_salts', ['day' => '2026-12-14', 'salt' => 'old']);

        self::assertSame('drawn', $salts->saltFor('2026-12-15'));
        self::assertSame(['2026-12-14', '2026-12-15'], $this->connection->fetchFirstColumn('SELECT day FROM phil_share_link_salts ORDER BY day'));

        $this->connection->insert('phil_share_link_salts', ['day' => '2026-12-17', 'salt' => 'ahead']);

        $salt = $salts->saltFor('2026-12-16');

        self::assertSame(64, \strlen($salt));
        self::assertSame($salt, $salts->saltFor('2026-12-16'));
        self::assertSame($salt, new DbalDailySalts($this->connection)->saltFor('2026-12-16'));
        self::assertSame(['2026-12-16', '2026-12-17'], $this->connection->fetchFirstColumn('SELECT day FROM phil_share_link_salts ORDER BY day'));
        self::assertNotSame($salt, $salts->saltFor('2026-12-18'));
        self::assertSame(['2026-12-18'], $this->connection->fetchFirstColumn('SELECT day FROM phil_share_link_salts ORDER BY day'));
    }

    public function testTheSaltDrawnMeanwhileByAnotherServerIsTheOneUsed(): void
    {
        $connection = $this->racing();
        $connection->insertFirst(ShareLinkTables::SALTS, ['day' => '2026-12-16', 'salt' => 'elsewhere']);

        self::assertSame('elsewhere', new DbalDailySalts($connection)->saltFor('2026-12-16'));
    }

    public function testTheLibraryWorksOnTheStores(): void
    {
        $links = new ShareLinks(new DbalShareLinkStore($this->connection), new DbalVisitStore($this->connection), new DbalDailySalts($this->connection), new TokenHasher(str_repeat('s', 32)));
        $now = new DateTimeImmutable('2026-12-16 10:00:00', new DateTimeZone('UTC'));
        $issued = $links->create('l-1', 'Beta testers', new SharedResource('document', '42'), 'owner', $now, alertThreshold: 2);

        self::assertTrue($links->open($issued->token, new SharedResource('document', '42'), $now, visitor: new Visitor('192.0.2.1', 'Firefox'))->isGranted());
        $second = $links->open($issued->token, new SharedResource('document', '42'), $now, visitor: new Visitor('192.0.2.2', 'Firefox'));

        self::assertEquals($now, $second->link?->alertedAt);
        self::assertSame(2, $links->visits('l-1')->unique);
    }

    public function testEachColumnHasItsTypeLengthAndNullability(): void
    {
        $schema = ShareLinkTables::configure(Schema::editor()->create());
        $describe = static function (string $table) use ($schema): array {
            $columns = [];
            foreach ($schema->getTable($table)->getColumns() as $column) {
                $columns[$column->getObjectName()->toString()] = \sprintf('%s %s%s', $column->getTypeName(), $column->getLength() ?? '-', $column->getNotnull() ? '' : ' null');
            }

            return $columns;
        };
        $string = Types::STRING;
        $integer = Types::INTEGER;

        self::assertSame([
            'id' => $string.' 255',
            'label' => $string.' 200',
            'resource_type' => $string.' 64',
            'resource_id' => $string.' 255',
            'includes_descendants' => Types::BOOLEAN.' -',
            'token_hash' => $string.' 64',
            'created_by' => $string.' 255',
            'created_at' => $string.' 27',
            'expires_at' => $string.' 27 null',
            'password_hash' => $string.' 255 null',
            'alert_threshold' => $integer.' - null',
            'alerted_at' => $string.' 27 null',
            'revoked_at' => $string.' 27 null',
            'revoked_by' => $string.' 255 null',
        ], $describe(ShareLinkTables::LINKS));
        self::assertSame(['link_id' => $string.' 255', 'day' => $string.' 10', 'fingerprint' => $string.' 64', 'openings' => $integer.' -'], $describe(ShareLinkTables::VISITS));
        self::assertSame(['day' => $string.' 10', 'salt' => $string.' 64'], $describe(ShareLinkTables::SALTS));
        self::assertSame([
            'id' => $string.' 32',
            'link_id' => $string.' 255',
            'email' => $string.' 254',
            'email_key' => $string.' 64',
            'token_hash' => $string.' 64',
            'sealed' => $string.' 1024',
            'locale' => $string.' 35',
            'status' => $string.' 16',
            'requested_at' => $string.' 27',
            'confirmed_at' => $string.' 27 null',
        ], $describe(ShareLinkTables::SUBSCRIPTIONS));
    }

    public function testASubscriptionIsKeptWithEachOfItsValues(): void
    {
        $store = new DbalSubscriptionStore($this->connection);
        $pending = $this->subscription('s-1', 'one');
        $confirmed = $this->subscription('s-2', 'two')->confirmed(new DateTimeImmutable('2026-12-17 05:00:00.5', new DateTimeZone('America/Toronto')));
        $store->save($pending);
        $store->save($confirmed);

        self::assertEquals($pending, $store->findByTokenHash(str_repeat('1', 64)));
        self::assertEquals($confirmed, $store->findByEmail('l-1', 'two'));
        self::assertNull($store->findByEmail('l-2', 'two'));
        self::assertNull($store->findByTokenHash(str_repeat('9', 64)));
        self::assertEquals([$confirmed], $store->confirmedFor('l-1'));
        self::assertSame([], $store->confirmedFor('l-2'));
        self::assertSame('2026-12-17T10:00:00.500000Z', $this->connection->fetchOne('SELECT confirmed_at FROM phil_share_link_subscriptions WHERE id = ?', ['s-2']));
    }

    public function testSavingASubscriptionAgainReplacesIt(): void
    {
        $store = new DbalSubscriptionStore($this->connection);
        $subscription = $this->subscription('s-1', 'one');
        $store->save($subscription);
        $store->save($subscription->stopped());

        self::assertEquals(1, $this->connection->fetchOne('SELECT COUNT(*) FROM phil_share_link_subscriptions'));
        self::assertSame(SubscriptionStatus::Stopped, $store->findByEmail('l-1', 'one')?->status);
    }

    public function testTheConfirmedSubscriptionsComeOldestFirst(): void
    {
        $store = new DbalSubscriptionStore($this->connection);
        $later = $this->subscription('s-1', 'one')->confirmed(new DateTimeImmutable('2026-12-18 10:00:00', new DateTimeZone('UTC')));
        $sooner = $this->subscription('s-2', 'two')->confirmed(new DateTimeImmutable('2026-12-17 10:00:00', new DateTimeZone('UTC')));
        $store->save($later);
        $store->save($sooner);

        self::assertSame(['s-2', 's-1'], array_map(static fn (Subscription $subscription): string => $subscription->id, $store->confirmedFor('l-1')));
    }

    public function testASubscriptionTheStoreCannotReadIsRefused(): void
    {
        $store = new DbalSubscriptionStore($this->connection);
        $store->save($this->subscription('s-1', 'one'));

        $this->connection->executeStatement("UPDATE phil_share_link_subscriptions SET requested_at = 'yesterday'");

        $this->expectException(InvalidShareLink::class);
        $this->expectExceptionMessageIsOrContains('"yesterday" is not a date of a subscription');

        $store->findByEmail('l-1', 'one');
    }

    public function testASubscriptionColumnThatIsNotTextIsRefused(): void
    {
        $store = new DbalSubscriptionStore($this->connection);
        $store->save($this->subscription('s-1', 'one'));
        // A table changed outside the migrations, whose column may hold nothing.
        $this->connection->executeStatement('ALTER TABLE phil_share_link_subscriptions RENAME TO kept');
        $this->connection->executeStatement('CREATE TABLE phil_share_link_subscriptions AS SELECT * FROM kept');
        $this->connection->executeStatement('UPDATE phil_share_link_subscriptions SET locale = NULL');

        $this->expectException(InvalidShareLink::class);
        $this->expectExceptionMessageIsOrContains('the column locale of a subscription is not text');

        $store->findByEmail('l-1', 'one');
    }

    public function testOneSubscriptionByLinkAndAddress(): void
    {
        $store = new DbalSubscriptionStore($this->connection);
        $store->save($this->subscription('s-1', 'one'));

        $this->expectException(UniqueConstraintViolationException::class);

        $this->connection->insert(ShareLinkTables::SUBSCRIPTIONS, ['id' => 's-2', 'link_id' => 'l-1', 'email' => 'x@example.com', 'email_key' => 'one', 'token_hash' => 'other', 'sealed' => 'x', 'locale' => 'en', 'status' => 'pending', 'requested_at' => 'x']);
    }

    private function subscription(string $id, string $emailKey): Subscription
    {
        return new Subscription($id, 'l-1', $emailKey.'@example.com', $emailKey, str_repeat(substr($id, -1), 64), 'sealed', 'fr-CA', SubscriptionStatus::Pending, new DateTimeImmutable('2026-12-16 10:00:00.125', new DateTimeZone('UTC')));
    }

    public function testAStoreReadsTheValuesADriverGivesAsText(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true, 'driverOptions' => [PDO::ATTR_STRINGIFY_FETCHES => true]]);
        foreach (ShareLinkTables::configure(Schema::editor()->create())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        $links = new ShareLinks(new DbalShareLinkStore($connection), new DbalVisitStore($connection), new DbalDailySalts($connection), new TokenHasher(str_repeat('s', 32)));
        $now = new DateTimeImmutable('2026-12-16 10:00:00', new DateTimeZone('UTC'));
        $issued = $links->create('l-1', 'Beta testers', new SharedResource('document', '42'), 'owner', $now, alertThreshold: 5);
        $links->open($issued->token, new SharedResource('document', '42'), $now, visitor: new Visitor('192.0.2.1', 'Firefox'));

        self::assertSame(5, $links->linksFor(new SharedResource('document', '42'))[0]->alertThreshold);
        self::assertSame(1, $links->visits('l-1')->total);
        self::assertSame(1, $links->visits('l-1')->unique);
    }

    public function testOnMySqlTheTextIsComparedByteByByte(): void
    {
        $schema = ShareLinkTables::configure(Schema::editor()->create(), new MySQLPlatform());

        self::assertSame('utf8mb4_bin', $schema->getTable(ShareLinkTables::LINKS)->getColumn('token_hash')->getCollation());
        self::assertNull(ShareLinkTables::configure(Schema::editor()->create())->getTable(ShareLinkTables::LINKS)->getColumn('token_hash')->getCollation());
    }

    public function testTheTablesAlreadyThereAreKept(): void
    {
        $schema = ShareLinkTables::configure(Schema::editor()->create());

        self::assertSame($schema->getTables(), ShareLinkTables::configure($schema)->getTables());
    }

    public function testTheTablesAreAddedToTheSchemaOfTheirConnectionOnly(): void
    {
        $other = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $listener = new ShareLinksSchemaListener($this->connection);

        $event = new GenerateSchemaEventArgs($this->manager($this->connection), Schema::editor()->create());
        $listener->postGenerateSchema($event);
        self::assertTrue($event->getSchema()->hasTable(ShareLinkTables::LINKS));
        self::assertTrue($event->getSchema()->hasTable(ShareLinkTables::VISITS));
        self::assertTrue($event->getSchema()->hasTable(ShareLinkTables::SALTS));
        self::assertTrue($event->getSchema()->hasTable(ShareLinkTables::SUBSCRIPTIONS));

        $event = new GenerateSchemaEventArgs($this->manager($other), Schema::editor()->create());
        $listener->postGenerateSchema($event);
        self::assertFalse($event->getSchema()->hasTable(ShareLinkTables::LINKS));
    }

    private function racing(): RacingConnection
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true, 'wrapperClass' => RacingConnection::class]);
        $this->assertInstanceOf(RacingConnection::class, $connection);

        foreach (ShareLinkTables::configure(Schema::editor()->create())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        return $connection;
    }

    private function link(string $id, string $type, string $resource, string $hash, string $created = '2026-12-16 10:00:00'): ShareLink
    {
        return new ShareLink($id, 'Beta testers', new SharedResource($type, $resource), false, $hash, 'owner', new DateTimeImmutable($created, new DateTimeZone('UTC')), null);
    }

    private function manager(Connection $connection): EntityManagerInterface
    {
        $manager = self::createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($connection);

        return $manager;
    }
}
