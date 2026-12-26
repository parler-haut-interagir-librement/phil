<?php

declare(strict_types=1);

namespace Phil\Invitations\Tests\Unit\Dbal;

use DateTimeImmutable;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Logging\Middleware;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Schema\Schema;
use LogicException;
use Override;
use Phil\Invitations\AcceptOutcome;
use Phil\Invitations\Contract\InvitationStoreInterface;
use Phil\Invitations\Dbal\DbalInvitationStore;
use Phil\Invitations\Exception\InvalidInvitation;
use Phil\Invitations\InvitationKind;
use Phil\Invitations\Tests\Unit\Fixture\Invitations;
use Phil\Invitations\Tests\Unit\Fixture\StatementTypes;
use Phil\Invitations\Tests\Unit\InvitationStoreTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use UnexpectedValueException;

/**
 * The DBAL store on SQLite in memory.
 */
#[CoversClass(DbalInvitationStore::class)]
final class DbalInvitationStoreTest extends InvitationStoreTestCase
{
    private ?Connection $connection = null;

    public function testTheSchemaHoldsBothTablesOnce(): void
    {
        $store = new DbalInvitationStore($this->connection(), 'acme_invitation', 'acme_acceptance');
        $schema = $store->configureSchema(Schema::editor()->create());
        $names = static fn (array $columns): array => array_map(static fn (UnqualifiedName $name): string => $name->toString(), $columns);
        $invitation = $schema->getTable('acme_invitation');
        $acceptance = $schema->getTable('acme_acceptance');

        self::assertSame(['id'], $names($invitation->getPrimaryKeyConstraint()?->getColumnNames() ?? []));
        self::assertSame(['invitation_id', 'member_id'], $names($acceptance->getPrimaryKeyConstraint()?->getColumnNames() ?? []));
        self::assertSame(IndexType::UNIQUE, $invitation->getIndex('acme_invitation_link')->getType());
        self::assertTrue($invitation->hasIndex('acme_invitation_address'));
        self::assertTrue($invitation->hasIndex('acme_invitation_inviter'));
        self::assertTrue($invitation->hasIndex('acme_invitation_expires'));
        self::assertSame(81, $invitation->getColumn('link_hash')->getLength());
        self::assertSame(81, $invitation->getColumn('address_hash')->getLength());
        self::assertSame(100, $invitation->getColumn('scope')->getLength());
        self::assertSame(191, $invitation->getColumn('inviter')->getLength());
        self::assertSame(191, $acceptance->getColumn('member_id')->getLength());
        self::assertFalse($invitation->getColumn('address_hash')->getNotnull());
        self::assertFalse($invitation->getColumn('allowed_domains')->getNotnull());
        self::assertFalse($invitation->getColumn('revoked_at')->getNotnull());
        self::assertFalse($invitation->getColumn('declined_at')->getNotnull());
        self::assertTrue($invitation->getColumn('expires_at')->getNotnull());
        self::assertCount(2, $store->configureSchema($schema)->getTables());
    }

    public function testAnAcceptanceUndoneWithTheApplicationsTransactionIsNewAgain(): void
    {
        $store = $this->store();
        $store->add(Invitations::make(id: self::ID_A), 'link-a');

        $accept = static fn (): AcceptOutcome => $store->accept(self::ID_A, ['link-a'], 'member-2', new DateTimeImmutable('2026-12-02 10:00:00'));

        try {
            $this->connection()->transactional(static function () use ($accept): never {
                self::assertSame(AcceptOutcome::Accepted, $accept());

                throw new LogicException('The membership could not be added.');
            });
        } catch (LogicException) {
            self::assertSame(AcceptOutcome::Accepted, $accept());
        }

        self::assertSame(1, $store->get(self::ID_A)?->uses);
    }

    public function testTheIdentifiersAreBinaryOnMySql(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_mysql', 'serverVersion' => '8.4.0']);
        $schema = new DbalInvitationStore($connection)->configureSchema(Schema::editor()->create());
        $table = $schema->getTable(DbalInvitationStore::INVITATION_TABLE);

        self::assertSame('utf8mb4_bin', $table->getColumn('scope')->getCollation());
        self::assertSame('utf8mb4', $table->getColumn('scope')->getCharset());
        self::assertNull($table->getColumn('created_at')->getCollation());
        self::assertSame('utf8mb4_bin', $schema->getTable(DbalInvitationStore::ACCEPTANCE_TABLE)->getColumn('member_id')->getCollation());
        self::assertNull(new DbalInvitationStore($this->connection())->configureSchema(Schema::editor()->create())->getTable(DbalInvitationStore::INVITATION_TABLE)->getColumn('scope')->getCollation());
    }

    public function testTheColumnsHaveTheirLengthsAndDefaults(): void
    {
        $schema = new DbalInvitationStore($this->connection())->configureSchema(Schema::editor()->create());
        $invitation = $schema->getTable(DbalInvitationStore::INVITATION_TABLE);

        self::assertSame(32, $invitation->getColumn('id')->getLength());
        self::assertSame(16, $invitation->getColumn('kind')->getLength());
        self::assertSame(32, $schema->getTable(DbalInvitationStore::ACCEPTANCE_TABLE)->getColumn('invitation_id')->getLength());
        self::assertSame(0, $invitation->getColumn('uses')->getDefault());
        self::assertSame(0, $invitation->getColumn('resends')->getDefault());
    }

    public function testEachStatementBindsTheTypeOfEachValue(): void
    {
        $logger = new StatementTypes();
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], new Configuration()->setMiddlewares([new Middleware($logger)]));

        foreach (new DbalInvitationStore($connection)->configureSchema(Schema::editor()->create())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        $store = new DbalInvitationStore($connection);
        $logger->statements = [];
        $now = new DateTimeImmutable('2026-12-02');
        $store->add(Invitations::make(id: self::ID_A, kind: InvitationKind::Shared, maxUses: 5, allowedDomains: ['example.org']), 'link-a');
        $store->accept(self::ID_A, ['link-a'], 'member-2', $now);
        $store->accept(self::ID_A, ['link-a'], 'member-2', $now);
        $store->decline(self::ID_A, ['link-a'], $now);
        $store->revoke(self::ID_A, $now);
        $store->purge(new DateTimeImmutable('2030-01-01'));

        self::assertSame([
            ['INSERT INTO ', ['STRING', 'STRING', 'STRING', 'STRING', 'STRING', 'INTEGER', 'INTEGER', 'NULL', 'INTEGER', 'STRING', 'INTEGER', 'INTEGER', 'NULL', 'NULL', 'STRING']],
            ['SELECT invit', ['STRING', 'STRING']],
            ['UPDATE phil_', ['STRING', 'STRING', 'INTEGER']],
            ['INSERT INTO ', ['STRING', 'STRING', 'INTEGER']],
            ['SELECT invit', ['STRING', 'STRING']],
            ['SELECT 1 FRO', ['STRING', 'STRING']],
            ['UPDATE phil_', ['INTEGER', 'STRING', 'STRING', 'STRING', 'INTEGER']],
            ['UPDATE phil_', ['INTEGER', 'STRING']],
            ['DELETE FROM ', ['INTEGER', 'INTEGER', 'INTEGER']],
            ['DELETE FROM ', ['INTEGER', 'INTEGER', 'INTEGER']],
        ], $logger->statements);
    }

    public function testATableNameIsCheckedWholeAndWithoutATrailingLineFeed(): void
    {
        foreach (['abc-def', "abc\n"] as $name) {
            try {
                new DbalInvitationStore($this->connection(), $name);
                self::fail('The name is refused.');
            } catch (InvalidInvitation $invalidInvitation) {
                self::assertStringContainsString('is not a table name', $invalidInvitation->getMessage());
            }
        }
    }

    public function testAnAcceptanceAndAnAlreadyAcceptedMemberLeaveNoTransaction(): void
    {
        $connection = $this->connection();
        $store = new DbalInvitationStore($connection);
        $store->add(Invitations::make(id: self::ID_A, kind: InvitationKind::Shared, maxUses: 5), 'link-a');

        self::assertSame(AcceptOutcome::Accepted, $store->accept(self::ID_A, ['link-a'], 'member-2', new DateTimeImmutable('2026-12-02')));
        self::assertFalse($connection->isTransactionActive());
        self::assertSame(AcceptOutcome::AlreadyAccepted, $store->accept(self::ID_A, ['link-a'], 'member-2', new DateTimeImmutable('2026-12-02')));
        self::assertFalse($connection->isTransactionActive());
    }

    public function testAnAcceptanceThroughAFormerLinkLeavesNoTransaction(): void
    {
        $connection = $this->connection();
        $store = new DbalInvitationStore($connection);
        $store->add(Invitations::make(id: self::ID_A, kind: InvitationKind::Shared, maxUses: 5), 'link-a');
        $store->accept(self::ID_A, ['link-a'], 'member-2', new DateTimeImmutable('2026-12-02'));
        $store->replaceLink(self::ID_A, 'link-a2', new DateTimeImmutable('2026-12-20'), 3);

        self::assertSame(AcceptOutcome::Unavailable, $store->accept(self::ID_A, ['link-a'], 'member-2', new DateTimeImmutable('2026-12-02')));
        self::assertFalse($connection->isTransactionActive());
    }

    public function testATableNameIsChecked(): void
    {
        $this->expectException(InvalidInvitation::class);
        $this->expectExceptionMessageIsOrContains('"Bad-Name" is not a table name');

        new DbalInvitationStore($this->connection(), 'Bad-Name');
    }

    public function testTheAcceptanceTableNameIsChecked(): void
    {
        $this->expectException(InvalidInvitation::class);
        $this->expectExceptionMessageIsOrContains('"1st" is not a table name');

        new DbalInvitationStore($this->connection(), 'ok', '1st');
    }

    public function testADuplicateLinkIsTheDatabasesError(): void
    {
        $store = new DbalInvitationStore($this->connection());
        $store->add(Invitations::make(id: self::ID_A), 'link-a');

        $this->expectException(UniqueConstraintViolationException::class);

        $store->add(Invitations::make(id: self::ID_B), 'link-a');
    }

    public function testAnAcceptanceRecordedMeanwhileReadsAlreadyAccepted(): void
    {
        $connection = $this->connection();
        $store = new DbalInvitationStore($connection);
        $store->add(Invitations::make(id: self::ID_A, kind: InvitationKind::Shared, maxUses: 5), 'link-a');
        // Another request inserts the same acceptance between this request's read and its insert: the trigger plays it.
        $connection->executeStatement(\sprintf("CREATE TRIGGER race BEFORE UPDATE ON %s BEGIN INSERT INTO %s (invitation_id, member_id, accepted_at) VALUES (NEW.id, 'member-2', 0); END", DbalInvitationStore::INVITATION_TABLE, DbalInvitationStore::ACCEPTANCE_TABLE));

        self::assertSame(AcceptOutcome::AlreadyAccepted, $store->accept(self::ID_A, ['link-a'], 'member-2', new DateTimeImmutable('2026-12-02')));
        self::assertFalse($connection->isTransactionActive());
        self::assertSame(0, $store->get(self::ID_A)?->uses);
    }

    public function testAFailureRollsTheAcceptanceBack(): void
    {
        $connection = $this->connection();
        $store = new DbalInvitationStore($connection);
        $store->add(Invitations::make(id: self::ID_A, kind: InvitationKind::Shared, maxUses: 5), 'link-a');

        $connection->executeStatement(\sprintf("CREATE TRIGGER broken BEFORE INSERT ON %s BEGIN SELECT RAISE(ABORT, 'broken'); END", DbalInvitationStore::ACCEPTANCE_TABLE));

        try {
            $store->accept(self::ID_A, ['link-a'], 'member-2', new DateTimeImmutable('2026-12-02'));
            self::fail('The failure is thrown.');
        } catch (DbalException $dbalException) {
            self::assertStringContainsString('broken', $dbalException->getMessage());
        }

        self::assertFalse($connection->isTransactionActive());
        self::assertSame(0, $store->get(self::ID_A)?->uses);
    }

    public function testAnUnavailableAcceptanceLeavesNoTransaction(): void
    {
        $connection = $this->connection();
        $store = new DbalInvitationStore($connection);
        $store->add(Invitations::make(id: self::ID_A, uses: 1), 'link-a');

        self::assertSame(AcceptOutcome::Unavailable, $store->accept(self::ID_A, ['link-a'], 'member-2', new DateTimeImmutable('2026-12-02')));
        self::assertFalse($connection->isTransactionActive());
    }

    public function testACorruptRowIsRefused(): void
    {
        $connection = $this->connection();
        $store = new DbalInvitationStore($connection);
        $store->add(Invitations::make(id: self::ID_A), 'link-a');

        $connection->executeStatement(\sprintf("UPDATE %s SET kind = 'other'", DbalInvitationStore::INVITATION_TABLE));

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('unknown kind');

        $store->get(self::ID_A);
    }

    public function testANonNumericCountIsRefused(): void
    {
        $connection = $this->connection();
        $store = new DbalInvitationStore($connection);
        $store->add(Invitations::make(id: self::ID_A), 'link-a');

        $connection->executeStatement(\sprintf("UPDATE %s SET uses = 'x'", DbalInvitationStore::INVITATION_TABLE));

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('is not a number');

        $store->get(self::ID_A);
    }

    public function testANonTextColumnIsRefused(): void
    {
        $connection = $this->connection();
        $store = new DbalInvitationStore($connection);
        $store->add(Invitations::make(id: self::ID_A), 'link-a');
        // A table whose columns carry no type keeps the integer an application wrote by mistake.
        $connection->executeStatement(\sprintf('ALTER TABLE %s RENAME TO typed', DbalInvitationStore::INVITATION_TABLE));
        $connection->executeStatement(\sprintf('CREATE TABLE %s (id, kind, scope, inviter, grant_data, created_at, expires_at, address_hash, max_uses, allowed_domains, uses, resends, revoked_at, declined_at, link_hash)', DbalInvitationStore::INVITATION_TABLE));
        $connection->executeStatement(\sprintf('INSERT INTO %s SELECT id, kind, 42, inviter, grant_data, created_at, expires_at, address_hash, max_uses, allowed_domains, uses, resends, revoked_at, declined_at, link_hash FROM typed', DbalInvitationStore::INVITATION_TABLE));

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('is not text');

        $store->get(self::ID_A);
    }

    #[Override]
    protected function store(): InvitationStoreInterface
    {
        return new DbalInvitationStore($this->connection());
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    private function connection(): Connection
    {
        if (!$this->connection instanceof Connection) {
            $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

            foreach (new DbalInvitationStore($this->connection)->configureSchema(Schema::editor()->create())->toSql($this->connection->getDatabasePlatform()) as $sql) {
                $this->connection->executeStatement($sql);
            }
        }

        return $this->connection;
    }
}
