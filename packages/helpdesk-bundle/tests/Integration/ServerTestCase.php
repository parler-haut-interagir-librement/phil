<?php

declare(strict_types=1);

namespace Phil\HelpdeskBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\ConversationBundle\Infrastructure\Doctrine\ConversationTables;
use Phil\HelpdeskBundle\Domain\Model\Ticket;
use Phil\HelpdeskBundle\Domain\Ticket\Status;
use Phil\HelpdeskBundle\Infrastructure\Doctrine\HelpdeskTables;
use Phil\HelpdeskBundle\Tests\Unit\Fixture\Desk;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * The help desk on a real server, read from the environment: its table and those of the conversations created, a request
 * opened, answered, assigned and resolved, the queues read by page and filter, the moments in UTC, and the erasure; a
 * conversation adopted as a request and answered by mail.
 */
abstract class ServerTestCase extends TestCase
{
    protected Connection $connection;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = $this->connect();

        foreach ([HelpdeskTables::AGENT, HelpdeskTables::MAIL, HelpdeskTables::TICKET, ConversationTables::RECEPTION, ConversationTables::MESSAGE, ConversationTables::PARTICIPANT, ConversationTables::CONVERSATION] as $table) {
            $this->connection->executeStatement('DROP TABLE IF EXISTS '.$table);
        }

        Desk::create($this->connection);
    }

    #[Override]
    protected function tearDown(): void
    {
        if (isset($this->connection)) {
            $this->connection->close();
        }
    }

    public function testARequestGoesThroughTheDesk(): void
    {
        $desk = new Desk(['billing', 'tech'], connection: $this->connection);
        $first = $desk->open('ada', 'billing');
        $desk->clock->modify('+1 minute');
        $second = $desk->open('bob', 'tech');
        $desk->clock->modify('+1 minute');

        $desk->helpdesk->reply($first, Desk::id('agent-1'), 'Looking into it.');
        $desk->helpdesk->answer($first, Desk::id('ada'), 'Thanks.');
        $desk->helpdesk->apply($first, 'resolve');

        $ticket = $desk->tickets->find($first);
        self::assertSame([Status::Resolved, 'agent-1', 'billing'], [$ticket?->status(), $ticket?->assignee()?->value, $ticket?->queue()->value]);
        self::assertSame('2026-11-13T10:02:00+00:00', $ticket?->updatedAt()->format(\DATE_ATOM));
        self::assertSame([$first->value, $second->value], array_map(static fn (Ticket $ticket): string => $ticket->conversation->value, $desk->helpdesk->desk()));
        self::assertSame([$second->value], array_map(static fn (Ticket $ticket): string => $ticket->conversation->value, $desk->helpdesk->desk(null, Status::New)));
        self::assertSame([$first->value], array_map(static fn (Ticket $ticket): string => $ticket->conversation->value, $desk->helpdesk->desk(Desk::queue('billing'), null, Desk::id('agent-1'))));
        self::assertCount(3, $desk->conversations->messages($first, 10));

        self::assertSame(1, $desk->tickets->forget(Desk::id('ada')));
        self::assertNull($desk->tickets->find($first)?->requester());
    }

    public function testAnAdoptedRequestIsAnsweredByMail(): void
    {
        $desk = new Desk(['billing'], connection: $this->connection);
        $chat = $desk->conversations->startOpen(Desk::id('visitor-1'), null, 'Are you open on Sunday?');
        $ticket = $desk->helpdesk->adopt($chat->id, Desk::id('visitor-1'), Desk::queue('billing'));
        $desk->helpdesk->reply($chat->id, Desk::id('agent-1'), 'Yes, from noon.');
        $desk->helpdesk->noteMail($chat->id, '<Reply-1@Desk.example>');
        $desk->helpdesk->noteMail($desk->open('bob'), 'reply-1@desk.example');

        $answered = $desk->helpdesk->answerByMail(Desk::id('visitor-1'), 'Thanks!', 'answer-1@mail.example', null, ['other@mail.example', 'REPLY-1@desk.example']);

        self::assertSame($ticket->conversation->value, $answered?->conversation->value);
        self::assertSame(Status::Open, $answered->status());
        self::assertCount(3, $desk->conversations->messages($chat->id, 10));
        self::assertSame($chat->id->value, $desk->helpdesk->ofMail('answer-1@mail.example')?->conversation->value);
        self::assertCount(2, $this->connection->fetchFirstColumn('SELECT message_id FROM '.HelpdeskTables::MAIL));
    }

    public function testAChangeWaitsForTheOneBeforeItAndKeepsWhatItWrote(): void
    {
        $desk = new Desk(['billing', 'tech'], connection: $this->connection);
        $id = $desk->open();
        $other = $this->impatient();
        $second = new Desk(['billing', 'tech'], connection: $other);

        $this->connection->beginTransaction();
        $desk->helpdesk->move($id, Desk::queue('tech'));

        try {
            $second->tickets->change($id, static fn (Ticket $ticket) => $ticket->assign(Desk::id('agent-1')));
            self::fail('A change did not wait for the one before it.');
        } catch (DriverException $driverException) {
            self::assertContains($driverException->getSQLState(), ['55P03', 'HY000'], $driverException->getMessage());
        }

        $this->connection->commit();
        $second->helpdesk->apply($id, 'resolve');
        $other->close();

        $ticket = $desk->tickets->find($id);
        self::assertSame(['tech', Status::Resolved], [$ticket?->queue()->value, $ticket?->status()]);
    }

    public function testTwoWorkersWithTheSameMailAnswerOnce(): void
    {
        $desk = new Desk(['billing'], connection: $this->connection);
        $id = $desk->open();
        $other = $this->impatient();
        $second = new Desk(['billing'], connection: $other);

        $this->connection->beginTransaction();
        $desk->helpdesk->answerMail($id, Desk::id('ada'), 'Here it is.', 'answer-1@mail.example');

        try {
            $second->helpdesk->answerMail($id, Desk::id('ada'), 'Here it is.', 'answer-1@mail.example');
            self::fail('The second worker did not wait for the first.');
        } catch (DriverException $driverException) {
            self::assertContains($driverException->getSQLState(), ['55P03', 'HY000'], $driverException->getMessage());
        }

        $this->connection->commit();
        self::assertSame($id->value, $second->helpdesk->answerMail($id, Desk::id('ada'), 'Here it is.', 'answer-1@mail.example')->conversation->value);
        $other->close();
        self::assertCount(2, $desk->conversations->messages($id, 5));
    }

    public function testAMailNotedAlreadyLeavesTheTransactionOfTheApplicationUsable(): void
    {
        $desk = new Desk(['billing'], connection: $this->connection);
        $first = $desk->open();
        $second = $desk->open('bob');
        $desk->helpdesk->noteMail($first, 'sent-1@desk.example');

        $this->connection->transactional(static function () use ($desk, $second): void {
            $desk->helpdesk->noteMail($second, 'sent-1@desk.example');
            $desk->tickets->enter($second, Desk::id('agent-1'));
            $desk->tickets->enter($second, Desk::id('agent-1'));
            $desk->helpdesk->noteMail($second, 'sent-2@desk.example');
        });

        self::assertSame($first->value, $desk->helpdesk->ofMail('sent-1@desk.example')?->conversation->value);
        self::assertSame($second->value, $desk->helpdesk->ofMail('sent-2@desk.example')?->conversation->value);
        self::assertEquals([Desk::id('agent-1')], $desk->tickets->agents($second));
    }

    public function testTheAgentsAreNotedByTheirExactIdentifier(): void
    {
        $desk = new Desk(['billing', 'tech'], connection: $this->connection);
        $id = $desk->open();
        $desk->helpdesk->reply($id, Desk::id('aB3x'), 'Hi');
        $desk->helpdesk->reply($id, Desk::id('Ab3X'), 'Hi');
        self::assertCount(2, $desk->tickets->agents($id));

        self::assertSame(1, $desk->helpdesk->releaseAgent(Desk::id('Ab3X')));
        self::assertSame(['aB3x', 'ada'], $this->sorted($desk->participants($id)));

        $desk->helpdesk->move($id, Desk::queue('tech'));
        self::assertSame(['ada'], $desk->participants($id));
    }

    #[TestWith(['ab3x'])]
    #[TestWith(['âb3x'])]
    public function testTheRequestsOfSomeoneWhoseIdentifierDiffersOnlyByCaseOrAccentStayApart(string $other): void
    {
        $desk = new Desk(['billing'], connection: $this->connection);
        $mine = $desk->open('Ab3x');
        $theirs = $desk->open($other);
        $desk->helpdesk->assign($mine, Desk::id('Ab3x-agent'), Desk::id('lead'));
        $desk->helpdesk->assign($theirs, Desk::id($other.'-agent'), Desk::id('lead'));

        self::assertSame([$mine->value], $this->conversations($desk->tickets->ofRequester(Desk::id('Ab3x'), 10)));
        self::assertSame([$theirs->value], $this->conversations($desk->tickets->ofRequester(Desk::id($other), 10)));
        self::assertSame([$mine->value], $this->conversations($desk->helpdesk->desk(null, null, Desk::id('Ab3x-agent'))));
        self::assertSame([$mine->value], $this->conversations($desk->tickets->concerning(Desk::id('Ab3x'))));
        self::assertSame([$theirs->value], $this->conversations($desk->tickets->concerning(Desk::id($other.'-agent'))));

        self::assertSame(1, $desk->tickets->forget(Desk::id('Ab3x')));
        self::assertSame(1, $desk->tickets->forget(Desk::id('Ab3x-agent')));
        self::assertSame([$other, $other.'-agent'], [$desk->tickets->find($theirs)?->requester()?->value, $desk->tickets->find($theirs)?->assignee()?->value]);
    }

    /**
     * @param list<Ticket> $tickets
     *
     * @return list<string>
     */
    private function conversations(array $tickets): array
    {
        return array_map(static fn (Ticket $ticket): string => $ticket->conversation->value, $tickets);
    }

    /**
     * A second connection, which gives up quickly on a lock.
     */
    private function impatient(): Connection
    {
        $connection = $this->connect();
        $connection->executeStatement($connection->getDatabasePlatform() instanceof PostgreSQLPlatform ? "SET lock_timeout = '300ms'" : 'SET innodb_lock_wait_timeout = 1');

        return $connection;
    }

    private function connect(): Connection
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        return DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
    }

    /**
     * @param list<string> $names
     *
     * @return list<string>
     */
    private function sorted(array $names): array
    {
        sort($names, \SORT_STRING);

        return $names;
    }
}
