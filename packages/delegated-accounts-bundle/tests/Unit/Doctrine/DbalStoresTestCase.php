<?php

declare(strict_types=1);

namespace Phil\DelegatedAccountsBundle\Tests\Unit\Doctrine;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Schema\Schema;
use JsonException;
use Override;
use Phil\DelegatedAccounts\ActingChain;
use Phil\DelegatedAccounts\Delegation;
use Phil\DelegatedAccounts\DelegationKind;
use Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DbalActingStore;
use Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DbalDelegationStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use UnexpectedValueException;

/**
 * Every promise of both stores on a database: what is saved comes back as saved, to the microsecond, and a row that
 * breaks a rule of a delegation or of a chain is refused.
 */
abstract class DbalStoresTestCase extends TestCase
{
    private const string DELEGATIONS = 'test_delegation';

    private const string SESSIONS = 'test_delegation_session';

    protected Connection $connection;

    private DbalDelegationStore $delegations;

    private DbalActingStore $sessions;

    private MockClock $clock;

    abstract protected function connect(): Connection;

    /**
     * Gives the table the collation of a server whose comparisons fold case and accents, where there is one.
     */
    protected function foldCaseAndAccents(string $table): void
    {
    }

    #[Override]
    protected function setUp(): void
    {
        $this->connection = $this->connect();
        $this->clock = new MockClock('2026-12-22 09:00:00', 'UTC');
        $this->delegations = new DbalDelegationStore($this->connection, self::DELEGATIONS);
        $this->sessions = new DbalActingStore($this->connection, $this->clock, self::SESSIONS);

        foreach ([self::DELEGATIONS, self::SESSIONS] as $table) {
            $this->connection->executeStatement('DROP TABLE IF EXISTS '.$table);
        }

        $manager = $this->connection->createSchemaManager();
        $schema = $this->sessions->configureSchema($this->delegations->configureSchema($manager->introspectSchema()));
        $manager->migrateSchema($schema);
    }

    #[Override]
    protected function tearDown(): void
    {
        // A server test skipped for want of a URL never connected.
        if (isset($this->connection)) {
            $this->connection->close();
        }
    }

    public function testTheSchemaGainsBothTablesOnce(): void
    {
        $schema = $this->sessions->configureSchema($this->delegations->configureSchema(Schema::editor()->create()));

        self::assertTrue($schema->hasTable(self::DELEGATIONS));
        self::assertTrue($schema->hasTable(self::SESSIONS));
        self::assertSame($schema, $this->delegations->configureSchema($schema));
        self::assertSame($schema, $this->sessions->configureSchema($schema));

        $delegations = $schema->getTable(self::DELEGATIONS);
        self::assertFalse($delegations->getColumn('ends_at')->getNotnull());
        self::assertTrue($delegations->getColumn('starts_at')->getNotnull());
        self::assertSame(255, $delegations->getColumn('actor_id')->getLength());
        self::assertTrue($delegations->getColumn('actor_id')->getNotnull());
        self::assertFalse($delegations->getColumn('context')->getNotnull());
        self::assertFalse($delegations->getColumn('revoked_by')->getNotnull());
        self::assertSame(16, $delegations->getColumn('kind')->getLength());
        self::assertTrue($delegations->hasIndex(self::DELEGATIONS.'_actor'));
        self::assertTrue($delegations->hasIndex(self::DELEGATIONS.'_subject'));
        self::assertTrue($delegations->hasIndex(self::DELEGATIONS.'_ends_at'));
        self::assertTrue($delegations->hasIndex(self::DELEGATIONS.'_revoked_at'));

        $sessions = $schema->getTable(self::SESSIONS);
        self::assertSame(64, $sessions->getColumn('session_hash')->getLength());
        self::assertSame(255, $sessions->getColumn('signed_in_account_id')->getLength());
        self::assertTrue($sessions->getColumn('session_hash')->getFixed());
        self::assertTrue($sessions->hasIndex(self::SESSIONS.'_saved_at'));
    }

    public function testADelegationComesBackAsSaved(): void
    {
        $delegation = $this->delegation('d-1', starts: '2026-12-22 08:00:00.123456', ends: '2026-12-22 17:00:00.654321', context: 'festival');
        $this->delegations->save($delegation);

        $read = $this->delegations->get('d-1');

        self::assertInstanceOf(Delegation::class, $read);
        self::assertSame(DelegationKind::Assistant, $read->kind);
        self::assertSame(['actor' => 'camille', 'subject' => 'front-desk', 'context' => 'festival', 'grantedBy' => 'manager'], ['actor' => $read->actorId, 'subject' => $read->subjectId, 'context' => $read->context, 'grantedBy' => $read->grantedBy]);
        self::assertSame(['tickets.refund', 'tickets.sell'], $read->rights);
        self::assertSame('2026-12-22 08:00:00.123456 UTC', $read->startsAt->format('Y-m-d H:i:s.u T'));
        self::assertSame('2026-12-22 17:00:00.654321', $read->endsAt?->format('Y-m-d H:i:s.u'));
        self::assertSame('2026-12-01 10:00:00.000001', $read->grantedAt->format('Y-m-d H:i:s.u'));
        self::assertFalse($read->endUnknown);
        self::assertNull($read->revokedAt);
        self::assertNull($read->revokedBy);
        self::assertNull($this->delegations->get('d-2'));
    }

    public function testADelegationWithoutEndOrContextComesBackSo(): void
    {
        $this->delegations->save($this->delegation('d-1', ends: null, kind: DelegationKind::Guardian));

        $read = $this->delegations->get('d-1');

        self::assertSame(DelegationKind::Guardian, $read?->kind);
        self::assertNull($read->endsAt);
        self::assertNull($read->context);
        self::assertFalse($read->endUnknown);
    }

    public function testADelegationWithAnUnknownEndIsNeverReadAsOneWithoutEnd(): void
    {
        $this->delegations->save(Delegation::withUnknownEnd('d-1', DelegationKind::Assistant, 'camille', 'front-desk', ['tickets.sell'], new DateTimeImmutable('2026-12-22 08:00:00'), 'provider', new DateTimeImmutable('2026-12-22 07:00:00'), 'festival'));

        $read = $this->delegations->get('d-1');

        self::assertTrue($read?->endUnknown);
        self::assertNull($read->endsAt);
        self::assertSame('festival', $read->context);
        self::assertFalse($read->holdsAt(new DateTimeImmutable('2026-12-22 09:00:00')));
    }

    public function testSavingAgainReplacesTheRow(): void
    {
        $delegation = $this->delegation('d-1');
        $this->delegations->save($delegation);
        $this->delegations->save($this->delegation('d-2'));
        $this->delegations->save($delegation->revoked('manager', new DateTimeImmutable('2026-12-22 12:00:00.5')));

        $read = $this->delegations->get('d-1');

        self::assertSame('2026-12-22 12:00:00.500000', $read?->revokedAt?->format('Y-m-d H:i:s.u'));
        self::assertSame('manager', $read->revokedBy);
        self::assertNull($this->delegations->get('d-2')?->revokedAt);
        self::assertEquals(2, $this->connection->fetchOne('SELECT COUNT(*) FROM '.self::DELEGATIONS));
    }

    public function testTheDelegationsOfAnAccountComeByStartThenId(): void
    {
        $this->delegations->save($this->delegation('d-3', starts: '2026-12-22 10:00:00'));
        $this->delegations->save($this->delegation('d-2', starts: '2026-12-22 08:00:00'));
        $this->delegations->save($this->delegation('d-1', starts: '2026-12-22 10:00:00'));
        $this->delegations->save($this->delegation('d-4', actor: 'alex', subject: 'box-office'));

        self::assertSame(['d-2', 'd-1', 'd-3'], $this->ids($this->delegations->ofActor('camille')));
        self::assertSame(['d-2', 'd-1', 'd-3'], $this->ids($this->delegations->ofSubject('front-desk')));
        self::assertSame(['d-4'], $this->ids($this->delegations->ofActor('alex')));
        self::assertSame(['d-4'], $this->ids($this->delegations->ofSubject('box-office')));
        self::assertSame([], $this->delegations->ofActor('front-desk'));
        self::assertSame([], $this->delegations->ofSubject('camille'));
    }

    /**
     * The table of an application created before its identifiers compared byte by byte.
     */
    public function testAccountsThatDifferByCaseOrAccentStayApartWhateverTheCollation(): void
    {
        $this->foldCaseAndAccents(self::DELEGATIONS);
        $this->delegations->save($this->delegation('d-1', actor: 'Ab12', subject: 'desk'));
        $this->delegations->save($this->delegation('d-2', actor: 'aB12', subject: 'DESK'));
        $this->delegations->save($this->delegation('d-3', actor: 'zoe', subject: 'été'));
        $this->delegations->save($this->delegation('d-4', actor: 'zoé', subject: 'ete'));

        foreach (['Ab12' => 'd-1', 'aB12' => 'd-2', 'zoe' => 'd-3', 'zoé' => 'd-4'] as $actor => $id) {
            self::assertSame([$id], $this->ids($this->delegations->ofActor($actor)));
        }

        foreach (['desk' => 'd-1', 'DESK' => 'd-2', 'été' => 'd-3', 'ete' => 'd-4'] as $subject => $id) {
            self::assertSame([$id], $this->ids($this->delegations->ofSubject($subject)));
        }
    }

    public function testAnIdThatDiffersByCaseNeverReadsNorReplacesAnother(): void
    {
        $this->foldCaseAndAccents(self::DELEGATIONS);
        $this->delegations->save($this->delegation('d-1'));

        self::assertNull($this->delegations->get('D-1'));

        try {
            $this->delegations->save($this->delegation('D-1', actor: 'mallory'));
        } catch (UniqueConstraintViolationException) {
            // The table takes both ids for one.
        }

        self::assertSame('camille', $this->delegations->get('d-1')?->actorId);
    }

    public function testTheDelegationsEndingInAWindowIncludeItsStartButNotItsEnd(): void
    {
        $this->delegations->save($this->delegation('at-start', ends: '2026-12-22 12:00:00'));
        $this->delegations->save($this->delegation('inside', ends: '2026-12-22 15:00:00'));
        $this->delegations->save($this->delegation('at-end', ends: '2026-12-22 18:00:00'));
        $this->delegations->save($this->delegation('before', ends: '2026-12-22 11:59:59.999999'));
        $this->delegations->save($this->delegation('no-end', ends: null));
        $this->delegations->save($this->delegation('revoked-inside', ends: '2026-12-31 00:00:00')->revoked('manager', new DateTimeImmutable('2026-12-22 13:00:00')));
        $this->delegations->save($this->delegation('revoked-at-end', ends: null)->revoked('manager', new DateTimeImmutable('2026-12-22 18:00:00')));
        $this->delegations->save($this->delegation('revoked-at-start', ends: null)->revoked('manager', new DateTimeImmutable('2026-12-22 12:00:00')));

        $ending = $this->delegations->endingBetween(new DateTimeImmutable('2026-12-22 12:00:00'), new DateTimeImmutable('2026-12-22 18:00:00'));

        self::assertEqualsCanonicalizing(['at-start', 'inside', 'revoked-inside', 'revoked-at-start'], $this->ids($ending));
    }

    public function testARowWhoseEndIsNeitherKnownNorUnknownIsRefused(): void
    {
        $this->delegations->save($this->delegation('d-1'));
        $this->connection->executeStatement(\sprintf('UPDATE %s SET end_unknown = 2', self::DELEGATIONS));

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('The delegation "d-1" has an end neither known nor unknown.');

        $this->delegations->get('d-1');
    }

    public function testARowOfAnUnknownKindIsRefused(): void
    {
        $this->delegations->save($this->delegation('d-1'));
        $this->connection->executeStatement(\sprintf("UPDATE %s SET kind = 'friend'", self::DELEGATIONS));

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('The delegation "d-1" has an unknown kind.');

        $this->delegations->get('d-1');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function rightsThatAreNotAList(): iterable
    {
        yield 'an object' => ['{"a":"tickets.sell"}'];
        yield 'a number in the list' => ['["tickets.sell",3]'];
        yield 'a string' => ['"tickets.sell"'];
    }

    #[DataProvider('rightsThatAreNotAList')]
    public function testRightsThatAreNotAListOfNamesAreRefused(string $rights): void
    {
        $this->delegations->save($this->delegation('d-1'));
        $this->connection->executeStatement(\sprintf('UPDATE %s SET rights = ?', self::DELEGATIONS), [$rights]);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('The rights of the delegation "d-1" are not a list of names.');

        $this->delegations->get('d-1');
    }

    public function testRightsNestedDeeperThanAListAreRefused(): void
    {
        $this->delegations->save($this->delegation('d-1'));
        $this->connection->executeStatement(\sprintf('UPDATE %s SET rights = ?', self::DELEGATIONS), ['[["tickets.sell"]]']);

        $this->expectException(JsonException::class);

        $this->delegations->get('d-1');
    }

    public function testAnUnknownSessionActsForNobody(): void
    {
        self::assertNull($this->sessions->load('session-1'));
    }

    public function testAChainComesBackForItsSessionOnly(): void
    {
        $this->sessions->save(new ActingChain('session-1', 'parent', ['child', 'club']));
        $this->sessions->save(new ActingChain('session-2', 'colleague', []));

        $chain = $this->sessions->load('session-1');

        self::assertSame(['session-1', 'parent', ['child', 'club']], [$chain?->sessionId, $chain?->signedInAccountId, $chain?->accounts]);
        self::assertSame([], $this->sessions->load('session-2')?->accounts);
        self::assertNull($this->sessions->load('session-3'));
    }

    public function testTheSessionIdIsKeptAsItsHashOnly(): void
    {
        $this->sessions->save(new ActingChain('session-1', 'parent', ['child']));

        self::assertSame([hash('sha256', 'session-1')], $this->connection->fetchFirstColumn('SELECT session_hash FROM '.self::SESSIONS));
    }

    public function testSavingAgainReplacesTheChainAndItsDate(): void
    {
        $this->sessions->save(new ActingChain('session-1', 'parent', ['child']));
        $this->sessions->save(new ActingChain('session-2', 'colleague', ['desk']));

        $this->clock->modify('+1 hour');
        $this->sessions->save(new ActingChain('session-1', 'parent', []));

        self::assertSame([], $this->sessions->load('session-1')?->accounts);
        self::assertSame(['colleague', ['desk']], [$this->sessions->load('session-2')?->signedInAccountId, $this->sessions->load('session-2')?->accounts]);
        self::assertEquals(2, $this->connection->fetchOne('SELECT COUNT(*) FROM '.self::SESSIONS));
        $this->sessions->forget('session-2');

        // Saved at ten o'clock: still there when purging before it, gone when purging after it.
        self::assertSame(0, $this->sessions->purge(new DateTimeImmutable('2026-12-22 10:00:00', new DateTimeZone('UTC'))));
        self::assertSame(1, $this->sessions->purge(new DateTimeImmutable('2026-12-22 10:00:00.000001', new DateTimeZone('UTC'))));
        self::assertNull($this->sessions->load('session-1'));
    }

    public function testForgettingASessionLeavesTheOthers(): void
    {
        $this->sessions->save(new ActingChain('session-1', 'parent', ['child']));
        $this->sessions->save(new ActingChain('session-2', 'parent', ['child']));
        $this->sessions->forget('session-1');
        $this->sessions->forget('session-3');

        self::assertNull($this->sessions->load('session-1'));
        self::assertNotNull($this->sessions->load('session-2'));
    }

    public function testThePurgeForgetsOnlyTheChainsSavedBefore(): void
    {
        $this->sessions->save(new ActingChain('old', 'parent', ['child']));
        $this->clock->modify('+31 days');
        $this->sessions->save(new ActingChain('new', 'parent', ['child']));

        self::assertSame(1, $this->sessions->purge(new DateTimeImmutable('2026-12-23 00:00:00', new DateTimeZone('UTC'))));
        self::assertNull($this->sessions->load('old'));
        self::assertNotNull($this->sessions->load('new'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function accountsThatAreNotAList(): iterable
    {
        yield 'an object' => ['{"a":"child"}'];
        yield 'a number in the list' => ['["child",3]'];
        yield 'a string' => ['"child"'];
    }

    #[DataProvider('accountsThatAreNotAList')]
    public function testAChainWhoseAccountsAreNotAListIsRefused(string $accounts): void
    {
        $this->sessions->save(new ActingChain('session-1', 'parent', ['child']));
        $this->connection->executeStatement(\sprintf('UPDATE %s SET accounts = ?', self::SESSIONS), [$accounts]);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('A stored acting chain must name the signed-in account and a list of accounts.');

        $this->sessions->load('session-1');
    }

    public function testAChainNestedDeeperThanAListIsRefused(): void
    {
        $this->sessions->save(new ActingChain('session-1', 'parent', ['child']));
        $this->connection->executeStatement(\sprintf('UPDATE %s SET accounts = ?', self::SESSIONS), ['[["child"]]']);

        $this->expectException(JsonException::class);

        $this->sessions->load('session-1');
    }

    /**
     * @param list<Delegation> $delegations
     *
     * @return list<string>
     */
    private function ids(array $delegations): array
    {
        return array_map(static fn (Delegation $delegation): string => $delegation->id, $delegations);
    }

    private function delegation(
        string $id,
        string $starts = '2026-12-22 08:00:00',
        ?string $ends = '2026-12-22 17:00:00',
        ?string $context = null,
        DelegationKind $kind = DelegationKind::Assistant,
        string $actor = 'camille',
        string $subject = 'front-desk',
    ): Delegation {
        return Delegation::until(
            $id,
            $kind,
            $actor,
            $subject,
            ['tickets.sell', 'tickets.refund'],
            new DateTimeImmutable($starts, new DateTimeZone('UTC')),
            null === $ends ? null : new DateTimeImmutable($ends, new DateTimeZone('UTC')),
            'manager',
            new DateTimeImmutable('2026-12-01 10:00:00.000001', new DateTimeZone('UTC')),
            $context,
        );
    }
}
