<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\TrustLevels\Pin;
use Phil\TrustLevels\PinKind;
use Phil\TrustLevels\PseudonymRecord;
use Phil\TrustLevels\TrustState;
use Phil\TrustLevelsBundle\Infrastructure\Doctrine\DbalPseudonymStore;
use Phil\TrustLevelsBundle\Infrastructure\Doctrine\DbalTrustStore;
use Phil\TrustLevelsBundle\Infrastructure\Doctrine\TrustTables;
use Phil\TrustLevelsBundle\Infrastructure\Privacy\TrustLevelsPrivacy;
use PHPUnit\Framework\TestCase;

/**
 * The stores on a real server read from the environment: instants in UTC to the second, a save that changes nothing,
 * keys that differ by case or accent kept apart, the first record of a pseudonym kept even inside the application's
 * transaction, and the export and the erasure of a member.
 */
abstract class ServerStoresTestCase extends TestCase
{
    /** The tables of these tests only, since the server is shared with the tests of other packages. */
    protected const string PREFIX = 'phil_trust_it_';

    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    public function testAStateComesBackWholeInUtcToTheSecond(): void
    {
        $store = $this->levels();
        $store->save(new TrustState(
            'member-1',
            'basic',
            new DateTimeImmutable('2026-06-01 08:30:15.75', new DateTimeZone('America/Toronto')),
            new DateTimeImmutable('2026-06-03 09:00:00 UTC'),
            new Pin(PinKind::Restricted, 'basic', 'moderator-1', 'Spam on the forum', new DateTimeImmutable('2026-06-02 10:00:00 UTC')),
        ));

        $state = $store->find('member-1');

        self::assertNotNull($state);
        self::assertSame('basic', $state->level);
        self::assertSame('2026-06-01 12:30:15.000000 UTC', $state->since->format('Y-m-d H:i:s.u T'));
        self::assertSame('2026-06-03 09:00:00 UTC', $state->failingSince?->format('Y-m-d H:i:s T'));
        self::assertSame(PinKind::Restricted, $state->pin?->kind);
        self::assertSame('moderator-1', $state->pin->by);
        self::assertSame('Spam on the forum', $state->pin->reason);
        self::assertSame('2026-06-02 10:00:00 UTC', $state->pin->at->format('Y-m-d H:i:s T'));
        self::assertNull($store->find('member-2'));
    }

    public function testSavingTheSameStateTwiceKeepsOneRowAndAChangeReplacesIt(): void
    {
        $store = $this->levels();
        $state = new TrustState('member-1', 'basic', new DateTimeImmutable('2026-06-01 00:00:00 UTC'));

        // MySQL counts the rows an UPDATE changes, not those it matches: the second save inserts, and the key refuses.
        $store->save($state);
        $store->save($state);
        $store->save(new TrustState('member-1', 'member', new DateTimeImmutable('2026-06-05 00:00:00 UTC')));

        self::assertSame('member', $store->find('member-1')?->level);
        self::assertEquals(1, $this->connection()->fetchOne('SELECT COUNT(*) FROM '.TrustTables::members(self::PREFIX)));
    }

    public function testASaveThatChangesNothingKeepsTheApplicationsTransactionAlive(): void
    {
        $store = $this->levels();
        $state = new TrustState('member-1', 'basic', new DateTimeImmutable('2026-06-01 00:00:00 UTC'));
        $store->save($state);

        $this->connection()->transactional(static function () use ($store, $state): void {
            $store->save($state);
            $store->save(new TrustState('member-2', 'basic', new DateTimeImmutable('2026-06-01 00:00:00 UTC')));
        });

        self::assertSame('basic', $store->find('member-2')?->level);
    }

    public function testMembersThatDifferByCaseOrAccentAreKeptApart(): void
    {
        $store = $this->levels();

        foreach (['Ann' => 'basic', 'ann' => 'member', 'ANN' => 'regular', 'ánn' => 'leader'] as $member => $level) {
            $store->save(new TrustState($member, $level, new DateTimeImmutable('2026-06-01 00:00:00 UTC')));
        }

        self::assertSame(['basic', 'member', 'regular', 'leader'], array_map(static fn (string $member): ?string => $store->find($member)?->level, ['Ann', 'ann', 'ANN', 'ánn']));
        self::assertEquals(4, $this->connection()->fetchOne('SELECT COUNT(*) FROM '.TrustTables::members(self::PREFIX)));
    }

    public function testPseudonymsThatDifferByCaseOrAccentAreKeptApart(): void
    {
        $store = $this->pseudonyms();
        $since = new DateTimeImmutable('2026-06-01 00:00:00 UTC');

        foreach (['Forum/1' => 'Ann', 'forum/1' => 'ann', 'FORUM/1' => 'ANN', 'fórum/1' => 'ánn'] as $context => $member) {
            $store->add(new PseudonymRecord('p-0123456789abcdef0123', $context, $member, $since));
        }

        $store->add(new PseudonymRecord('P-0123456789ABCDEF0123', 'forum/1', 'other', $since));

        self::assertSame(['Ann', 'ann', 'ANN', 'ánn'], array_map(static fn (string $context): ?string => $store->find($context, 'p-0123456789abcdef0123')?->member, ['Forum/1', 'forum/1', 'FORUM/1', 'fórum/1']));
        self::assertSame('other', $store->find('forum/1', 'P-0123456789ABCDEF0123')?->member);
        self::assertSame(['forum/1'], array_map(static fn (PseudonymRecord $record): string => $record->context, $store->of('ann')));
    }

    public function testThePseudonymKeepsItsFirstRecordEvenInsideTheApplicationsTransaction(): void
    {
        $store = $this->pseudonyms();
        $store->add(new PseudonymRecord('p-0123456789abcdef0123', 'forum/1', 'member-1', new DateTimeImmutable('2026-06-01 08:00:00', new DateTimeZone('Europe/Paris'))));

        $this->connection()->transactional(static function () use ($store): void {
            $store->add(new PseudonymRecord('p-0123456789abcdef0123', 'forum/1', 'member-2', new DateTimeImmutable('2026-06-02 00:00:00 UTC')));
            $store->add(new PseudonymRecord('p-00000000000000000002', 'forum/1', 'member-2', new DateTimeImmutable('2026-06-02 00:00:00 UTC')));
        });

        $record = $store->find('forum/1', 'p-0123456789abcdef0123');
        self::assertSame('member-1', $record?->member);
        self::assertSame('2026-06-01 06:00:00 UTC', $record->since->format('Y-m-d H:i:s T'));
        self::assertSame('member-2', $store->find('forum/1', 'p-00000000000000000002')?->member);
    }

    public function testTheExportAndTheErasureOfAMember(): void
    {
        $levels = $this->levels();
        $pseudonyms = $this->pseudonyms();
        $levels->save(new TrustState('moderator-1', 'leader', new DateTimeImmutable('2026-06-01 00:00:00 UTC')));
        $levels->save(new TrustState('member-1', 'basic', new DateTimeImmutable('2026-06-01 00:00:00 UTC'), null, new Pin(PinKind::Restricted, 'basic', 'moderator-1', 'Spam', new DateTimeImmutable('2026-06-03 00:00:00 UTC'))));
        $levels->save(new TrustState('member-2', 'member', new DateTimeImmutable('2026-06-01 00:00:00 UTC'), null, new Pin(PinKind::Granted, 'member', 'moderator-1', 'Runs the study group', new DateTimeImmutable('2026-06-02 00:00:00 UTC'))));

        $pseudonyms->add(new PseudonymRecord('p-0000000000000000000b', 'forum/2', 'moderator-1', new DateTimeImmutable('2026-06-02 08:00:00 UTC')));
        $pseudonyms->add(new PseudonymRecord('p-0000000000000000000a', 'course:intro', 'moderator-1', new DateTimeImmutable('2026-06-03 08:00:00 UTC')));
        $pseudonyms->add(new PseudonymRecord('p-0000000000000000000c', 'forum/2', 'member-1', new DateTimeImmutable('2026-06-03 08:00:00 UTC')));

        $privacy = new TrustLevelsPrivacy($levels, $pseudonyms, prefix: self::PREFIX);

        self::assertSame([
            'level' => ['level' => 'leader', 'since' => '2026-06-01T00:00:00+00:00', 'failing_since' => null, 'pin' => null],
            'pins_set' => [
                ['kind' => 'granted', 'level' => 'member', 'reason' => 'Runs the study group', 'at' => '2026-06-02T00:00:00+00:00'],
                ['kind' => 'restricted', 'level' => 'basic', 'reason' => 'Spam', 'at' => '2026-06-03T00:00:00+00:00'],
            ],
            'pseudonyms' => [
                ['context' => 'course:intro', 'handle' => 'p-0000000000000000000a', 'since' => '2026-06-03T08:00:00+00:00'],
                ['context' => 'forum/2', 'handle' => 'p-0000000000000000000b', 'since' => '2026-06-02T08:00:00+00:00'],
            ],
        ], $privacy->export(DataSubject::fromString('moderator-1')));

        $report = $privacy->erase(DataSubject::fromString('moderator-1'));
        $again = $privacy->erase(DataSubject::fromString('moderator-1'));

        self::assertEquals($report, $again);
        self::assertSame(ErasureEffect::Deleted, $report->effects[TrustTables::members(self::PREFIX)]);
        self::assertSame([], $privacy->export(DataSubject::fromString('moderator-1')));
        self::assertSame(DbalTrustStore::ERASED, $levels->find('member-1')?->pin?->by);
        self::assertSame(DbalTrustStore::ERASED, $levels->find('member-2')?->pin?->by);
        self::assertCount(1, $pseudonyms->of('member-1'));
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    /**
     * The tables of these tests, created afresh.
     */
    protected function connection(): Connection
    {
        if ($this->connection instanceof Connection) {
            return $this->connection;
        }

        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server (phil-dev services up).', $this->variable()));
        }

        $connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $this->connection = $connection;
        $schema = TrustTables::configure(Schema::editor()->create(), self::PREFIX, $connection->getDatabasePlatform());

        foreach ($schema->getTables() as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS '.$table->getObjectName()->toString());
        }

        $manager = $connection->createSchemaManager();

        foreach ($schema->getTables() as $table) {
            $manager->createTable($table);
        }

        return $connection;
    }

    private function levels(): DbalTrustStore
    {
        return new DbalTrustStore($this->connection(), self::PREFIX);
    }

    private function pseudonyms(): DbalPseudonymStore
    {
        return new DbalPseudonymStore($this->connection(), self::PREFIX);
    }
}
