<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use InvalidArgumentException;
use Override;
use Phil\TrustLevels\Pin;
use Phil\TrustLevels\PinKind;
use Phil\TrustLevels\PseudonymRecord;
use Phil\TrustLevels\TrustState;
use Phil\TrustLevelsBundle\Application\Exception\StoredTrustUnreadable;
use Phil\TrustLevelsBundle\Application\Exception\TrustLevelsBundleExceptionInterface;
use Phil\TrustLevelsBundle\Infrastructure\Doctrine\DbalPseudonymStore;
use Phil\TrustLevelsBundle\Infrastructure\Doctrine\DbalTrustStore;
use Phil\TrustLevelsBundle\Infrastructure\Doctrine\TrustTables;
use Phil\TrustLevelsBundle\Tests\Unit\Fixture\InsertCountingConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DbalTrustStore::class)]
#[CoversClass(DbalPseudonymStore::class)]
#[CoversClass(TrustTables::class)]
#[CoversClass(StoredTrustUnreadable::class)]
final class DbalStoresTest extends TestCase
{
    private Connection $connection;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (TrustTables::configure($this->emptySchema(), 'app_trust_')->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }
    }

    public function testTheTablesAreNamedAfterThePrefix(): void
    {
        self::assertSame('phil_trust_member', TrustTables::members());
        self::assertSame('phil_trust_pseudonym', TrustTables::pseudonyms());
        self::assertSame('app_trust_member', TrustTables::members('app_trust_'));
        self::assertSame('app_trust_pseudonym', TrustTables::pseudonyms('app_trust_'));
        self::assertSame(['app_trust_member', 'app_trust_pseudonym'], $this->connection->fetchFirstColumn("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name"));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedPrefixes(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['Trust_'];
        yield 'digit first' => ['1trust_'];
        yield 'dash' => ['trust-'];
        yield 'too long' => ['a'.str_repeat('b', 40)];
        yield 'line feed' => ["trust_\n"];
    }

    #[DataProvider('refusedPrefixes')]
    public function testAPrefixOutsideTheRuleIsRefused(string $prefix): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('A table prefix is a lowercase letter then up to 39 lowercase letters, digits or "_".');

        TrustTables::members($prefix);
    }

    public function testThePseudonymTableChecksItsPrefixToo(): void
    {
        $this->expectException(InvalidArgumentException::class);

        TrustTables::pseudonyms('Trust_');
    }

    public function testTheLongestPrefixIsAccepted(): void
    {
        self::assertSame('a'.str_repeat('b', 39).'member', TrustTables::members('a'.str_repeat('b', 39)));
    }

    public function testTheTablesAreAddedOnce(): void
    {
        $schema = TrustTables::configure($this->emptySchema());
        $again = TrustTables::configure($schema);

        self::assertCount(2, $again->getTables());
        self::assertSame(['phil_trust_member', 'phil_trust_pseudonym'], $this->names(array_map(static fn (Table $table): string => $table->getObjectName()->toString(), $again->getTables())));
    }

    public function testTheKeysCompareByteByByteOnMySql(): void
    {
        $schema = TrustTables::configure($this->emptySchema(), TrustTables::DEFAULT_PREFIX, new MySQLPlatform());
        $members = $schema->getTable('phil_trust_member');
        $pseudonyms = $schema->getTable('phil_trust_pseudonym');

        self::assertSame('utf8mb4_bin', $members->getColumn('member')->getCollation());
        self::assertSame('utf8mb4', $members->getColumn('member')->getCharset());
        self::assertNull($members->getColumn('level')->getCollation());
        self::assertNull($members->getColumn('pin_by')->getCollation());
        self::assertSame('utf8mb4_bin', $pseudonyms->getColumn('context')->getCollation());
        self::assertSame('utf8mb4_bin', $pseudonyms->getColumn('handle')->getCollation());
        self::assertSame('utf8mb4_bin', $pseudonyms->getColumn('member')->getCollation());
    }

    public function testOtherPlatformsKeepTheDefaultCollation(): void
    {
        $schema = TrustTables::configure($this->emptySchema(), TrustTables::DEFAULT_PREFIX, new PostgreSQLPlatform());

        self::assertNull($schema->getTable('phil_trust_member')->getColumn('member')->getCollation());
        self::assertNull($schema->getTable('phil_trust_pseudonym')->getColumn('handle')->getCollation());
    }

    public function testTheColumns(): void
    {
        $schema = TrustTables::configure($this->emptySchema());
        $members = $schema->getTable('phil_trust_member');
        $pseudonyms = $schema->getTable('phil_trust_pseudonym');

        self::assertSame(191, $members->getColumn('member')->getLength());
        self::assertSame(64, $members->getColumn('level')->getLength());
        self::assertSame(16, $members->getColumn('pin_kind')->getLength());
        self::assertSame(64, $members->getColumn('pin_level')->getLength());
        self::assertSame(191, $members->getColumn('pin_by')->getLength());
        self::assertSame(500, $members->getColumn('pin_reason')->getLength());
        self::assertTrue($members->getColumn('member')->getNotnull());
        self::assertTrue($members->getColumn('level')->getNotnull());
        self::assertTrue($members->getColumn('since')->getNotnull());
        self::assertFalse($members->getColumn('failing_since')->getNotnull());
        self::assertFalse($members->getColumn('pin_kind')->getNotnull());
        self::assertFalse($members->getColumn('pin_at')->getNotnull());
        self::assertSame(100, $pseudonyms->getColumn('context')->getLength());
        self::assertSame(22, $pseudonyms->getColumn('handle')->getLength());
        self::assertSame(191, $pseudonyms->getColumn('member')->getLength());
        self::assertTrue($pseudonyms->getColumn('context')->getNotnull());
        self::assertTrue($pseudonyms->getColumn('handle')->getNotnull());
        self::assertTrue($pseudonyms->getColumn('member')->getNotnull());
        self::assertTrue($pseudonyms->getColumn('since')->getNotnull());
        self::assertTrue($pseudonyms->hasIndex('phil_trust_pseudonym_member'));
        self::assertSame(['member'], array_map(static fn (IndexedColumn $column): string => $column->getColumnName()->toString(), $pseudonyms->getIndex('phil_trust_pseudonym_member')->getIndexedColumns()));
        self::assertSame(['context', 'handle'], $this->columnNames($pseudonyms));
        self::assertSame(['member'], $this->columnNames($members));
    }

    public function testAMemberNeverSavedIsNotFound(): void
    {
        self::assertNull($this->trustStore()->find('member-1'));
    }

    public function testAStateComesBackAsSavedInUtc(): void
    {
        $store = $this->trustStore();
        $since = new DateTimeImmutable('2026-06-01 08:30:15', new DateTimeZone('America/Toronto'));
        $store->save(new TrustState('member-1', 'basic', $since));

        $state = $store->find('member-1');

        self::assertNotNull($state);
        self::assertSame('member-1', $state->member);
        self::assertSame('basic', $state->level);
        self::assertSame('2026-06-01 12:30:15 UTC', $state->since->format('Y-m-d H:i:s T'));
        self::assertNull($state->failingSince);
        self::assertNull($state->pin);
        self::assertSame('2026-06-01 12:30:15', $this->connection->fetchOne('SELECT since FROM app_trust_member'));
    }

    public function testAStateWithAGraceAndAPinComesBackWhole(): void
    {
        $store = $this->trustStore();
        $at = new DateTimeImmutable('2026-06-02 10:00:00 UTC');
        $store->save(new TrustState('member-1', 'regular', new DateTimeImmutable('2026-05-01 00:00:00 UTC'), new DateTimeImmutable('2026-06-03 09:00:00 UTC'), new Pin(PinKind::Granted, 'member', 'moderator-1', 'Runs the study group', $at)));

        $state = $store->find('member-1');

        self::assertNotNull($state);
        self::assertSame('2026-06-03 09:00:00', $state->failingSince?->format('Y-m-d H:i:s'));
        self::assertNotNull($state->pin);
        self::assertSame(PinKind::Granted, $state->pin->kind);
        self::assertSame('member', $state->pin->level);
        self::assertSame('moderator-1', $state->pin->by);
        self::assertSame('Runs the study group', $state->pin->reason);
        self::assertSame('2026-06-02 10:00:00', $state->pin->at->format('Y-m-d H:i:s'));
    }

    public function testASaveReplacesTheFormerStateOfThatMemberOnly(): void
    {
        $store = $this->trustStore();
        $store->save(new TrustState('member-1', 'basic', new DateTimeImmutable('2026-06-01 00:00:00 UTC'), new DateTimeImmutable('2026-06-02 00:00:00 UTC'), new Pin(PinKind::Restricted, 'basic', 'moderator-1', 'Spam', new DateTimeImmutable('2026-06-01 00:00:00 UTC'))));
        $store->save(new TrustState('member-2', 'newcomer', new DateTimeImmutable('2026-06-01 00:00:00 UTC')));
        $store->save(new TrustState('member-1', 'member', new DateTimeImmutable('2026-06-05 00:00:00 UTC')));

        $first = $store->find('member-1');

        self::assertSame('member', $first?->level);
        self::assertSame('2026-06-05', $first->since->format('Y-m-d'));
        self::assertNull($first->failingSince);
        self::assertNull($first->pin);
        self::assertSame('newcomer', $store->find('member-2')?->level);
        self::assertEquals(2, $this->connection->fetchOne('SELECT COUNT(*) FROM app_trust_member'));
    }

    public function testSavingTheSameStateTwiceKeepsOneRow(): void
    {
        $store = $this->trustStore();
        $state = new TrustState('member-1', 'basic', new DateTimeImmutable('2026-06-01 00:00:00 UTC'));

        $store->save($state);
        $store->save($state);

        self::assertEquals(1, $this->connection->fetchOne('SELECT COUNT(*) FROM app_trust_member'));
    }

    public function testAMemberAlreadyKnownIsUpdatedWithoutAnInsert(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true, 'wrapperClass' => InsertCountingConnection::class]);
        self::assertInstanceOf(InsertCountingConnection::class, $connection);

        foreach (TrustTables::configure($this->emptySchema(), 'app_trust_')->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        $store = new DbalTrustStore($connection, 'app_trust_');
        $store->save(new TrustState('member-1', 'basic', new DateTimeImmutable('2026-06-01 00:00:00 UTC')));
        $store->save(new TrustState('member-2', 'basic', new DateTimeImmutable('2026-06-01 00:00:00 UTC')));
        $store->save(new TrustState('member-1', 'member', new DateTimeImmutable('2026-06-05 00:00:00 UTC')));
        $store->save(new TrustState('member-2', 'member', new DateTimeImmutable('2026-06-05 00:00:00 UTC')));

        self::assertSame(2, $connection->inserts);
        self::assertSame('member', $store->find('member-1')?->level);
        self::assertSame('member', $store->find('member-2')?->level);
    }

    public function testMembersCompareExactly(): void
    {
        $store = $this->trustStore();
        $store->save(new TrustState('Member-1', 'basic', new DateTimeImmutable('2026-06-01 00:00:00 UTC')));

        self::assertNull($store->find('member-1'));
        self::assertSame('basic', $store->find('Member-1')?->level);
    }

    public function testAnUnknownPinKindIsUnreadable(): void
    {
        $this->insertMember(['pin_kind' => 'banned', 'pin_level' => 'basic', 'pin_by' => 'moderator-1', 'pin_reason' => 'Spam', 'pin_at' => '2026-06-01 00:00:00']);

        $this->expectException(StoredTrustUnreadable::class);
        $this->expectExceptionMessageIsOrContains('The column "pin_kind" of the table "app_trust_member" holds a value the bundle does not write.');

        $this->trustStore()->find('member-1');
    }

    public function testAPinWithoutItsLevelIsUnreadable(): void
    {
        $this->insertMember(['pin_kind' => 'granted', 'pin_by' => 'moderator-1', 'pin_reason' => 'Spam', 'pin_at' => '2026-06-01 00:00:00']);

        $this->expectException(StoredTrustUnreadable::class);
        $this->expectExceptionMessageIsOrContains('The column "pin_level" of the table "app_trust_member" holds a value the bundle does not write.');

        $this->trustStore()->find('member-1');
    }

    public function testAnInstantTheBundleDoesNotWriteIsUnreadable(): void
    {
        $this->insertMember(['since' => 'yesterday']);

        try {
            $this->trustStore()->find('member-1');
            self::fail('The row was read.');
        } catch (StoredTrustUnreadable $storedTrustUnreadable) {
            self::assertInstanceOf(TrustLevelsBundleExceptionInterface::class, $storedTrustUnreadable);
            self::assertSame('The column "since" of the table "app_trust_member" holds a value the bundle does not write.', $storedTrustUnreadable->getMessage());
        }
    }

    public function testAFailingSinceTheBundleDoesNotWriteIsUnreadable(): void
    {
        $this->insertMember(['failing_since' => '2026-13-45']);

        $this->expectExceptionMessageIsOrContains('The column "failing_since" of the table "app_trust_member"');

        $this->trustStore()->find('member-1');
    }

    public function testAPinInstantTheBundleDoesNotWriteIsUnreadable(): void
    {
        $this->insertMember(['pin_kind' => 'granted', 'pin_level' => 'basic', 'pin_by' => 'moderator-1', 'pin_reason' => 'Spam', 'pin_at' => 'soon']);

        $this->expectExceptionMessageIsOrContains('The column "pin_at" of the table "app_trust_member"');

        $this->trustStore()->find('member-1');
    }

    public function testAnInstantIsReadToTheSecondWhateverFollows(): void
    {
        $instant = TrustTables::read('2026-06-01 12:30:15.123456+00', 'table', 'column');

        self::assertSame('2026-06-01 12:30:15.000000 UTC', $instant->format('Y-m-d H:i:s.u T'));
        self::assertSame('2026-06-01 12:30:15', TrustTables::write(new DateTimeImmutable('2026-06-01 12:30:15.987654 UTC')));
    }

    public function testAnInstantThatIsNotTextIsUnreadable(): void
    {
        $this->expectException(StoredTrustUnreadable::class);

        TrustTables::read(20260601, 'table', 'column');
    }

    public function testAPseudonymNeverRecordedIsNotFound(): void
    {
        self::assertNull($this->pseudonymStore()->find('course:intro', 'p-0123456789abcdef0123'));
    }

    public function testThePseudonymKeepsItsFirstRecord(): void
    {
        $store = $this->pseudonymStore();
        $store->add(new PseudonymRecord('p-0123456789abcdef0123', 'course:intro', 'member-1', new DateTimeImmutable('2026-06-01 08:00:00', new DateTimeZone('Europe/Paris'))));
        $store->add(new PseudonymRecord('p-0123456789abcdef0123', 'course:intro', 'member-2', new DateTimeImmutable('2026-06-02 08:00:00 UTC')));
        $store->add(new PseudonymRecord('p-0123456789abcdef0123', 'forum/42', 'member-3', new DateTimeImmutable('2026-06-03 08:00:00 UTC')));

        $record = $store->find('course:intro', 'p-0123456789abcdef0123');

        self::assertNotNull($record);
        self::assertSame('p-0123456789abcdef0123', $record->handle);
        self::assertSame('course:intro', $record->context);
        self::assertSame('member-1', $record->member);
        self::assertSame('2026-06-01 06:00:00 UTC', $record->since->format('Y-m-d H:i:s T'));
        self::assertSame('member-3', $store->find('forum/42', 'p-0123456789abcdef0123')?->member);
        self::assertNull($store->find('course:other', 'p-0123456789abcdef0123'));
    }

    public function testAPseudonymWithoutItsMemberIsUnreadable(): void
    {
        $this->connection->executeStatement('CREATE TABLE loose_pseudonym (context VARCHAR(100), handle VARCHAR(22), member VARCHAR(191), since VARCHAR(19))');
        $this->connection->insert('loose_pseudonym', ['context' => 'forum/1', 'handle' => 'p-0123456789abcdef0123', 'member' => null, 'since' => '2026-06-01 00:00:00']);

        $this->expectException(StoredTrustUnreadable::class);
        $this->expectExceptionMessageIsOrContains('The column "member" of the table "loose_pseudonym" holds a value the bundle does not write.');

        new DbalPseudonymStore($this->connection, 'loose_')->find('forum/1', 'p-0123456789abcdef0123');
    }

    public function testTheDefaultPrefix(): void
    {
        foreach (TrustTables::configure($this->emptySchema())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }

        new DbalTrustStore($this->connection)->save(new TrustState('member-1', 'basic', new DateTimeImmutable('2026-06-01 00:00:00 UTC')));
        new DbalPseudonymStore($this->connection)->add(new PseudonymRecord('p-0123456789abcdef0123', 'forum/1', 'member-1', new DateTimeImmutable('2026-06-01 00:00:00 UTC')));

        self::assertEquals(1, $this->connection->fetchOne('SELECT COUNT(*) FROM phil_trust_member'));
        self::assertEquals(1, $this->connection->fetchOne('SELECT COUNT(*) FROM phil_trust_pseudonym'));
    }

    public function testThePinsAMemberSetComeOldestFirstWithoutTheirTargets(): void
    {
        $store = $this->trustStore();
        $store->save(new TrustState('member-1', 'basic', new DateTimeImmutable('2026-06-01 00:00:00 UTC'), null, new Pin(PinKind::Restricted, 'basic', 'moderator-1', 'Spam', new DateTimeImmutable('2026-06-03 00:00:00 UTC'))));
        $store->save(new TrustState('member-2', 'member', new DateTimeImmutable('2026-06-01 00:00:00 UTC'), null, new Pin(PinKind::Granted, 'member', 'moderator-1', 'Runs the study group', new DateTimeImmutable('2026-06-02 00:00:00 UTC'))));
        $store->save(new TrustState('member-0', 'member', new DateTimeImmutable('2026-06-01 00:00:00 UTC'), null, new Pin(PinKind::Granted, 'member', 'moderator-1', 'Same instant', new DateTimeImmutable('2026-06-03 00:00:00 UTC'))));
        $store->save(new TrustState('member-3', 'member', new DateTimeImmutable('2026-06-01 00:00:00 UTC'), null, new Pin(PinKind::Granted, 'member', 'moderator-2', 'Other moderator', new DateTimeImmutable('2026-06-01 00:00:00 UTC'))));
        $store->save(new TrustState('moderator-1', 'leader', new DateTimeImmutable('2026-06-01 00:00:00 UTC')));

        $pins = $store->pinsSetBy('moderator-1');

        self::assertSame(['Runs the study group', 'Same instant', 'Spam'], array_map(static fn (Pin $pin): string => $pin->reason, $pins));
        self::assertSame([PinKind::Granted, PinKind::Granted, PinKind::Restricted], array_map(static fn (Pin $pin): PinKind => $pin->kind, $pins));
        self::assertSame([], $store->pinsSetBy('member-1'));
        self::assertSame([], $store->pinsSetBy('Moderator-1'));
    }

    public function testForgettingAMemberDeletesTheirRowAndUnnamesThePinsTheySet(): void
    {
        $store = $this->trustStore();
        $store->save(new TrustState('moderator-1', 'leader', new DateTimeImmutable('2026-06-01 00:00:00 UTC'), null, new Pin(PinKind::Granted, 'leader', 'admin-1', 'Moderates the forum', new DateTimeImmutable('2026-06-01 00:00:00 UTC'))));
        $store->save(new TrustState('member-1', 'basic', new DateTimeImmutable('2026-06-01 00:00:00 UTC'), null, new Pin(PinKind::Restricted, 'basic', 'moderator-1', 'Spam', new DateTimeImmutable('2026-06-03 00:00:00 UTC'))));
        $store->save(new TrustState('member-2', 'member', new DateTimeImmutable('2026-06-01 00:00:00 UTC'), null, new Pin(PinKind::Granted, 'member', 'moderator-2', 'Other moderator', new DateTimeImmutable('2026-06-01 00:00:00 UTC'))));

        $store->forget('moderator-1');
        $store->forget('moderator-1');

        self::assertNull($store->find('moderator-1'));
        self::assertSame(DbalTrustStore::ERASED, $store->find('member-1')?->pin?->by);
        self::assertSame('Spam', $store->find('member-1')->pin->reason);
        self::assertSame('moderator-2', $store->find('member-2')?->pin?->by);
        self::assertSame([], $store->pinsSetBy('moderator-1'));
        self::assertEquals(2, $this->connection->fetchOne('SELECT COUNT(*) FROM app_trust_member'));
    }

    public function testForgettingAMemberIsAllOrNothing(): void
    {
        $this->connection->executeStatement("CREATE TRIGGER refuse_unnaming BEFORE UPDATE OF pin_by ON app_trust_member BEGIN SELECT RAISE(ABORT, 'refused'); END");
        $store = $this->trustStore();
        $store->save(new TrustState('moderator-1', 'leader', new DateTimeImmutable('2026-06-01 00:00:00 UTC')));
        $store->save(new TrustState('member-1', 'basic', new DateTimeImmutable('2026-06-01 00:00:00 UTC'), null, new Pin(PinKind::Restricted, 'basic', 'moderator-1', 'Spam', new DateTimeImmutable('2026-06-03 00:00:00 UTC'))));

        try {
            $store->forget('moderator-1');
            self::fail('The erasure went through.');
        } catch (DriverException) {
        }

        self::assertSame('leader', $store->find('moderator-1')?->level);
    }

    public function testThePseudonymsAMemberWearsComeByContextThenHandle(): void
    {
        $store = $this->pseudonymStore();
        $store->add(new PseudonymRecord('p-0000000000000000000b', 'forum/2', 'member-1', new DateTimeImmutable('2026-06-01 08:00:00', new DateTimeZone('Europe/Paris'))));
        $store->add(new PseudonymRecord('p-0000000000000000000a', 'forum/2', 'member-1', new DateTimeImmutable('2026-06-02 08:00:00 UTC')));
        $store->add(new PseudonymRecord('p-0000000000000000000c', 'course:intro', 'member-1', new DateTimeImmutable('2026-06-03 08:00:00 UTC')));
        $store->add(new PseudonymRecord('p-0000000000000000000d', 'forum/2', 'member-2', new DateTimeImmutable('2026-06-03 08:00:00 UTC')));

        $records = $store->of('member-1');

        self::assertSame(['course:intro', 'forum/2', 'forum/2'], array_map(static fn (PseudonymRecord $record): string => $record->context, $records));
        self::assertSame(['p-0000000000000000000c', 'p-0000000000000000000a', 'p-0000000000000000000b'], array_map(static fn (PseudonymRecord $record): string => $record->handle, $records));
        self::assertSame(['member-1'], array_values(array_unique(array_map(static fn (PseudonymRecord $record): string => $record->member, $records))));
        self::assertSame('2026-06-01 06:00:00 UTC', $records[2]->since->format('Y-m-d H:i:s T'));
        self::assertSame([], $store->of('Member-1'));
    }

    public function testForgettingAMemberDeletesThePseudonymsTheyWearOnly(): void
    {
        $store = $this->pseudonymStore();
        $store->add(new PseudonymRecord('p-0000000000000000000a', 'forum/2', 'member-1', new DateTimeImmutable('2026-06-02 08:00:00 UTC')));
        $store->add(new PseudonymRecord('p-0000000000000000000c', 'course:intro', 'member-1', new DateTimeImmutable('2026-06-03 08:00:00 UTC')));
        $store->add(new PseudonymRecord('p-0000000000000000000d', 'forum/2', 'member-2', new DateTimeImmutable('2026-06-03 08:00:00 UTC')));

        $store->forget('member-1');
        $store->forget('member-1');

        self::assertSame([], $store->of('member-1'));
        self::assertNull($store->find('forum/2', 'p-0000000000000000000a'));
        self::assertSame('member-2', $store->find('forum/2', 'p-0000000000000000000d')?->member);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unreadablePseudonyms(): iterable
    {
        yield 'context' => ['context', "(NULL, 'p-0123456789abcdef0123', 'member-1', '2026-06-01 00:00:00')"];
        yield 'handle' => ['handle', "('forum/1', NULL, 'member-1', '2026-06-01 00:00:00')"];
        yield 'since' => ['since', "('forum/1', 'p-0123456789abcdef0123', 'member-1', 'never')"];
    }

    #[DataProvider('unreadablePseudonyms')]
    public function testAPseudonymOfAMemberTheBundleDidNotWriteIsUnreadable(string $column, string $values): void
    {
        $this->connection->executeStatement('CREATE TABLE loose_pseudonym (context VARCHAR(100), handle VARCHAR(22), member VARCHAR(191), since VARCHAR(19))');
        $this->connection->executeStatement('INSERT INTO loose_pseudonym (context, handle, member, since) VALUES '.$values);

        $this->expectException(StoredTrustUnreadable::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The column "%s" of the table "loose_pseudonym" holds a value the bundle does not write.', $column));

        new DbalPseudonymStore($this->connection, 'loose_')->of('member-1');
    }

    /**
     * @param array<string, string> $values
     */
    private function insertMember(array $values): void
    {
        $this->connection->executeStatement('CREATE TABLE loose_member (member VARCHAR(191), level VARCHAR(64), since VARCHAR(30), failing_since VARCHAR(30), pin_kind VARCHAR(16), pin_level VARCHAR(64), pin_by VARCHAR(191), pin_reason VARCHAR(500), pin_at VARCHAR(30))');
        $this->connection->insert('loose_member', $values + ['member' => 'member-1', 'level' => 'basic', 'since' => '2026-06-01 00:00:00']);
        $this->connection->executeStatement('DROP TABLE app_trust_member');
        $this->connection->executeStatement('ALTER TABLE loose_member RENAME TO app_trust_member');
    }

    private function trustStore(): DbalTrustStore
    {
        return new DbalTrustStore($this->connection, 'app_trust_');
    }

    private function pseudonymStore(): DbalPseudonymStore
    {
        return new DbalPseudonymStore($this->connection, 'app_trust_');
    }

    /**
     * @param list<string> $names
     *
     * @return list<string>
     */
    private function names(array $names): array
    {
        sort($names);

        return $names;
    }

    /**
     * @return list<string>
     */
    private function columnNames(Table $table): array
    {
        return array_map(static fn (UnqualifiedName $name): string => $name->toString(), $table->getPrimaryKeyConstraint()?->getColumnNames() ?? []);
    }

    private function emptySchema(): Schema
    {
        return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true])->createSchemaManager()->introspectSchema();
    }
}
