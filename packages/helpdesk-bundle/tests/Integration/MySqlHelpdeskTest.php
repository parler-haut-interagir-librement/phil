<?php

declare(strict_types=1);

namespace Phil\HelpdeskBundle\Tests\Integration;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Override;
use Phil\HelpdeskBundle\Application\Helpdesk;
use Phil\HelpdeskBundle\Domain\Model\Ticket;
use Phil\HelpdeskBundle\Infrastructure\Doctrine\DbalMailThreadRepository;
use Phil\HelpdeskBundle\Infrastructure\Doctrine\DbalTicketRepository;
use Phil\HelpdeskBundle\Infrastructure\Doctrine\HelpdeskTables;
use Phil\HelpdeskBundle\Tests\Unit\Fixture\Desk;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The help desk on MySQL 8, at `PHIL_TEST_MYSQL_URL`, whose default collation folds case and accents.
 */
#[CoversClass(DbalTicketRepository::class)]
#[CoversClass(DbalMailThreadRepository::class)]
#[CoversClass(HelpdeskTables::class)]
#[CoversClass(Helpdesk::class)]
#[Group('mysql')]
final class MySqlHelpdeskTest extends ServerTestCase
{
    public function testTheSchemaDiffBringsTheTableOfAnEarlierVersionToTheBinaryCollation(): void
    {
        $requests = $this->requestsOfAnEarlierVersion();
        $manager = $this->connection->createSchemaManager();
        $current = $this->ticketTable($this->connection->getDatabasePlatform());
        $statements = $this->connection->getDatabasePlatform()->getAlterTableSQL(
            $manager->createComparator()->compareTables($manager->introspectTableByUnquotedName(HelpdeskTables::TICKET), $current),
        );
        self::assertNotSame([], $statements);

        foreach ($statements as $statement) {
            $this->connection->executeStatement($statement);
        }

        $this->assertMigrated($requests);
    }

    #[TestWith(['doc/installation.md'])]
    #[TestWith(['doc/fr/installation.md'])]
    public function testTheStatementOfTheUpgradeGuideDoesTheSame(string $guide): void
    {
        $requests = $this->requestsOfAnEarlierVersion();
        self::assertSame(1, preg_match('/^ALTER TABLE phil_helpdesk_ticket\b[^;]+;/m', (string) file_get_contents(\dirname(__DIR__, 2).'/'.$guide), $statement));
        $this->connection->executeStatement($statement[0]);

        $this->assertMigrated($requests);
    }

    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }

    /**
     * The table as 0.4.0 made it, in the server's default collation, with the requests of `alice` and of `Alice`.
     *
     * @return array{string, string}
     */
    private function requestsOfAnEarlierVersion(): array
    {
        $this->connection->executeStatement('DROP TABLE '.HelpdeskTables::TICKET);

        foreach ($this->connection->getDatabasePlatform()->getCreateTableSQL($this->ticketTable(null)) as $statement) {
            $this->connection->executeStatement($statement);
        }

        $desk = new Desk(connection: $this->connection);
        $requests = [$desk->open('alice')->value, $desk->open('Alice')->value];
        self::assertCount(2, $desk->tickets->ofRequester(Desk::id('alice'), 10), 'the server folds case by default');

        return $requests;
    }

    /**
     * @param array{string, string} $requests
     */
    private function assertMigrated(array $requests): void
    {
        $manager = $this->connection->createSchemaManager();
        $current = $this->ticketTable($this->connection->getDatabasePlatform());
        self::assertTrue($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName(HelpdeskTables::TICKET), $current)->isEmpty());

        $tickets = new DbalTicketRepository($this->connection);

        foreach (['alice', 'Alice'] as $index => $requester) {
            self::assertSame([$requests[$index]], array_map(static fn (Ticket $ticket): string => $ticket->conversation->value, $tickets->ofRequester(Desk::id($requester), 10)));
        }
    }

    private function ticketTable(?AbstractPlatform $platform): Table
    {
        return HelpdeskTables::configure(Schema::editor()->create(), $platform)->getTable(HelpdeskTables::TICKET);
    }
}
