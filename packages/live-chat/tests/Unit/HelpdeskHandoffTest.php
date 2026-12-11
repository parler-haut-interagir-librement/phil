<?php

declare(strict_types=1);

namespace Phil\LiveChat\Tests\Unit;

use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\ConversationBundle\Domain\Model\Message;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;
use Phil\HelpdeskBundle\Application\Contract\QueueAccess;
use Phil\HelpdeskBundle\Application\Helpdesk;
use Phil\HelpdeskBundle\Application\Queue;
use Phil\HelpdeskBundle\Application\Queues;
use Phil\HelpdeskBundle\Domain\Exception\InvalidQueue;
use Phil\HelpdeskBundle\Domain\Ticket\Status;
use Phil\HelpdeskBundle\Infrastructure\Doctrine\DbalTicketRepository;
use Phil\HelpdeskBundle\Infrastructure\Doctrine\HelpdeskTables;
use Phil\LiveChat\ChatStatus;
use Phil\LiveChat\HelpdeskHandoff;
use Phil\LiveChat\LiveChat;
use Phil\LiveChat\Tests\Unit\Fixture\Desk;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An offline chat handed to phil/helpdesk-bundle: its conversation becomes a request, nothing copied.
 */
#[CoversClass(HelpdeskHandoff::class)]
final class HelpdeskHandoffTest extends TestCase
{
    public function testAnOfflineChatBecomesARequestOnItsOwnConversation(): void
    {
        $desk = new Desk();

        foreach (HelpdeskTables::configure(Schema::editor()->create())->toSql($desk->connection->getDatabasePlatform()) as $sql) {
            $desk->connection->executeStatement($sql);
        }

        $tickets = new DbalTicketRepository($desk->connection);
        $helpdesk = new Helpdesk(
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

    public function testTheQueueIsNamedWhenTheHandOffIsBuilt(): void
    {
        $desk = new Desk();
        $helpdesk = new Helpdesk(
            new DbalTicketRepository($desk->connection),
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

        $this->expectException(InvalidQueue::class);

        new HelpdeskHandoff($helpdesk, 'Not a queue');
    }
}
