<?php

declare(strict_types=1);

namespace Phil\LiveChat\Tests\Unit;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\ConversationBundle\Application\Contract\WritingGuard;
use Phil\ConversationBundle\Application\Event\MessageSent;
use Phil\ConversationBundle\Domain\Exception\WritingRefused;
use Phil\ConversationBundle\Domain\Model\Message;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;
use Phil\HelpdeskBundle\Application\Contract\QueueAccess;
use Phil\HelpdeskBundle\Application\Helpdesk;
use Phil\HelpdeskBundle\Application\Queue;
use Phil\HelpdeskBundle\Application\Queues;
use Phil\HelpdeskBundle\Domain\Exception\InvalidQueue;
use Phil\HelpdeskBundle\Domain\Ticket\Status;
use Phil\HelpdeskBundle\Infrastructure\Conversation\ClosedRequestGuard;
use Phil\HelpdeskBundle\Infrastructure\Conversation\FollowMessages;
use Phil\HelpdeskBundle\Infrastructure\Doctrine\DbalTicketRepository;
use Phil\HelpdeskBundle\Infrastructure\Doctrine\HelpdeskTables;
use Phil\LiveChat\ChatStatus;
use Phil\LiveChat\Exception\ChatNotOpen;
use Phil\LiveChat\HelpdeskHandoff;
use Phil\LiveChat\LiveChat;
use Phil\LiveChat\Tests\Unit\Fixture\Desk;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * An offline chat handed to phil/helpdesk-bundle: its conversation becomes a request, nothing copied.
 */
#[CoversClass(HelpdeskHandoff::class)]
final class HelpdeskHandoffTest extends TestCase
{
    public function testAnOfflineChatBecomesARequestOnItsOwnConversation(): void
    {
        $desk = new Desk();

        foreach (HelpdeskTables::configure(Schema::editor()->create(), $desk->connection->getDatabasePlatform())->toSql($desk->connection->getDatabasePlatform()) as $sql) {
            $desk->connection->executeStatement($sql);
        }

        $tickets = new DbalTicketRepository($desk->connection);
        $helpdesk = $this->helpdesk($tickets, $desk);
        $desk->availability->available = false;
        $chat = new LiveChat($desk->conversations, $desk->store, $desk->clock, $desk->availability, new HelpdeskHandoff($helpdesk, 'support'));

        $pass = $chat->start('Are you open on Sunday?', 'Ada');

        $request = $tickets->find(ConversationId::fromString($pass->chat));
        self::assertSame([Status::New, 'support', $pass->visitor], [$request?->status(), $request?->queue()->value, $request?->requester()?->value]);
        self::assertSame(ChatStatus::Offline, $chat->chat($pass->chat)->status, 'the chat stays in the queue');

        $helpdesk->reply(ConversationId::fromString($pass->chat), ParticipantId::fromString('agent-1'), 'Yes, from noon.');

        self::assertSame(
            ['Are you open on Sunday?', 'Yes, from noon.'],
            array_map(static fn (Message $message): ?string => $message->body, $chat->visitorThread($pass->chat, $pass->token)),
            'the visitor reads the answer in the chat',
        );
        self::assertCount(2, $desk->conversations->messages(ConversationId::fromString($pass->chat), 10), 'nothing is copied');
    }

    public function testTheChatFollowsTheRequestItBecame(): void
    {
        $dispatcher = new EventDispatcher();
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $tickets = new DbalTicketRepository($connection);
        $desk = new Desk(connection: $connection, dispatcher: $dispatcher, guards: [new ClosedRequestGuard($tickets)]);

        foreach (HelpdeskTables::configure(Schema::editor()->create(), $connection->getDatabasePlatform())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        $helpdesk = $this->helpdesk($tickets, $desk);
        $dispatcher->addListener(MessageSent::class, new FollowMessages($helpdesk)(...));
        $desk->availability->available = false;
        $chat = new LiveChat($desk->conversations, $desk->store, $desk->clock, $desk->availability, new HelpdeskHandoff($helpdesk, 'support'));
        $pass = $chat->start('Are you open on Sunday?', 'Ada');
        $id = ConversationId::fromString($pass->chat);
        $helpdesk->reply($id, ParticipantId::fromString('agent-1'), 'Yes, from noon.');
        self::assertSame(Status::Waiting, $tickets->find($id)?->status());

        $chat->visitorSay($pass->chat, $pass->token, 'And on Monday?');
        self::assertSame(Status::Open, $tickets->find($id)->status(), "the visitor's answer brings the request back to the agents");

        $helpdesk->apply($id, 'close');

        try {
            $chat->visitorSay($pass->chat, $pass->token, 'Hello?');
            self::fail('A closed request took a message through its chat.');
        } catch (ChatNotOpen $chatNotOpen) {
            self::assertSame(ChatNotOpen::closed($pass->chat)->getMessage(), $chatNotOpen->getMessage());
        }

        self::assertCount(3, $desk->conversations->messages($id, 10));
    }

    public function testAnAgentWritesNoMoreInAChatWhoseConversationIsClosed(): void
    {
        $guard = new class implements WritingGuard {
            public bool $closed = false;

            #[Override]
            public function check(ConversationId $id, ParticipantId $author): void
            {
                if ($this->closed) {
                    throw WritingRefused::closed();
                }
            }
        };
        $desk = new Desk(guards: [$guard]);
        $pass = $desk->chat->start('Hello', 'Ada');
        $desk->chat->take($pass->chat, 'agent-1');
        $guard->closed = true;

        $this->expectException(ChatNotOpen::class);
        $this->expectExceptionMessageIs(ChatNotOpen::closed($pass->chat)->getMessage());

        $desk->chat->agentSay($pass->chat, 'agent-1', 'Hi');
    }

    public function testTheQueueIsNamedWhenTheHandOffIsBuilt(): void
    {
        $desk = new Desk();
        $helpdesk = $this->helpdesk(new DbalTicketRepository($desk->connection), $desk);

        $this->expectException(InvalidQueue::class);

        new HelpdeskHandoff($helpdesk, 'Not a queue');
    }

    private function helpdesk(DbalTicketRepository $tickets, Desk $desk): Helpdesk
    {
        return new Helpdesk(
            $tickets,
            $desk->conversations,
            Queues::fromDeclarations(['support' => ['label' => 'queue.support', 'roles' => ['ROLE_SUPPORT']]]),
            new class implements QueueAccess {
                #[Override]
                public function mayWork(Queue $queue): bool
                {
                    return true;
                }
            },
            $desk->clock,
        );
    }
}
