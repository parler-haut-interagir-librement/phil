<?php

declare(strict_types=1);

namespace Phil\HelpdeskBundle\Tests\Unit\Application;

use Phil\ConversationBundle\Domain\Exception\InvalidConversation;
use Phil\ConversationBundle\Domain\Exception\NotAParticipant;
use Phil\ConversationBundle\Domain\Model\Message;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;
use Phil\HelpdeskBundle\Application\Event\TicketAssigned;
use Phil\HelpdeskBundle\Application\Helpdesk;
use Phil\HelpdeskBundle\Domain\Exception\TicketNotFound;
use Phil\HelpdeskBundle\Domain\Ticket\Status;
use Phil\HelpdeskBundle\Infrastructure\Doctrine\DbalTicketRepository;
use Phil\HelpdeskBundle\Tests\Unit\Fixture\Desk;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The agents the help desk brings into the conversation of a request, and when they leave it.
 */
#[CoversClass(Helpdesk::class)]
#[CoversClass(DbalTicketRepository::class)]
final class AgentsOfARequestTest extends TestCase
{
    public function testTheAgentsOfAQueueReadARequestNoMoreOnceItMoved(): void
    {
        $desk = new Desk(['billing', 'tech']);
        $id = $desk->open();
        $desk->helpdesk->reply($id, Desk::id('agent-1'), 'Looking into it.');
        $desk->helpdesk->reply($id, Desk::id('agent-2'), 'Me too.');
        $desk->clock->modify('+1 minute');

        $desk->helpdesk->move($id, Desk::queue('tech'), Desk::id('lead'));

        self::assertSame(['ada'], $desk->participants($id));
        self::assertSame([], $desk->tickets->agents($id));
        $ticket = $desk->tickets->find($id);
        self::assertSame(['tech', null, '2026-11-13T10:01:00+00:00'], [$ticket?->queue()->value, $ticket?->assignee(), $ticket?->updatedAt()->format(\DATE_ATOM)]);
        self::assertSame([null, 'lead'], $this->lastAssigned($desk));

        $desk->helpdesk->reply($id, Desk::id('agent-1'), 'I work both queues.');
        self::assertSame(['ada', 'agent-1'], $desk->participants($id), 'an agent who answers again comes back');

        $this->expectException(NotAParticipant::class);

        $desk->conversations->thread($id, Desk::id('agent-2'));
    }

    public function testAMoveIsAnnouncedOnlyWhenItTakesTheRequestFromSomeoneAndSomeoneDidIt(): void
    {
        $desk = new Desk(['billing', 'tech']);
        $free = $desk->open();
        $desk->helpdesk->move($free, Desk::queue('tech'), Desk::id('lead'));
        self::assertNull(array_last($desk->events->of(TicketAssigned::class)));

        $assigned = $desk->open();
        $desk->helpdesk->assign($assigned, Desk::id('agent-1'), Desk::id('lead'));
        $desk->helpdesk->move($assigned, Desk::queue('tech'));
        self::assertCount(1, $desk->events->of(TicketAssigned::class));
        self::assertNull($desk->tickets->find($assigned)?->assignee());
    }

    public function testARequestMovedToItsOwnQueueStaysAsItIs(): void
    {
        $desk = new Desk();
        $id = $desk->open();
        $desk->helpdesk->reply($id, Desk::id('agent-1'), 'Looking into it.');
        $before = $desk->tickets->find($id);
        $desk->clock->modify('+1 minute');

        $desk->helpdesk->move($id, Desk::queue('billing'), Desk::id('lead'));

        self::assertEquals($before, $desk->tickets->find($id));
        self::assertSame(['ada', 'agent-1'], $desk->participants($id));
        self::assertCount(1, $desk->events->of(TicketAssigned::class));
    }

    public function testTheAssigneeReplacedOrRemovedLeaves(): void
    {
        $desk = new Desk();
        $id = $desk->open();

        $desk->helpdesk->assign($id, Desk::id('agent-1'), Desk::id('lead'));
        $desk->helpdesk->assign($id, Desk::id('agent-1'), Desk::id('lead'));
        self::assertSame(['ada', 'agent-1'], $desk->participants($id), 'assigned again, they stay');

        $desk->helpdesk->assign($id, Desk::id('agent-2'), Desk::id('lead'));
        self::assertSame(['ada', 'agent-2'], $desk->participants($id));

        $desk->clock->modify('+1 minute');
        $desk->helpdesk->assign($id, null, Desk::id('lead'));
        self::assertSame(['ada'], $desk->participants($id));
        self::assertSame([], $desk->tickets->agents($id));
        self::assertSame('2026-11-13T10:01:00+00:00', $desk->tickets->find($id)?->updatedAt()->format(\DATE_ATOM));
    }

    public function testAnAgentWhoLeftByThemselvesIsTakenOutWithoutAFuss(): void
    {
        $desk = new Desk(['billing', 'tech']);
        $id = $desk->open();
        $desk->helpdesk->reply($id, Desk::id('agent-1'), 'Looking into it.');
        $desk->conversations->leave($id, Desk::id('agent-1'));

        $desk->helpdesk->move($id, Desk::queue('tech'));

        self::assertSame('tech', $desk->tickets->find($id)?->queue()->value);
        self::assertSame([], $desk->tickets->agents($id));
    }

    public function testWhoTookPartBeforeTheHelpDeskStays(): void
    {
        $desk = new Desk(['billing', 'tech']);
        $chat = $desk->conversations->startGroup(Desk::id('visitor-1'), [Desk::id('host')], null, 'Hello');
        $desk->helpdesk->adopt($chat->id, Desk::id('visitor-1'), Desk::queue('billing'));

        $desk->helpdesk->assign($chat->id, Desk::id('host'), Desk::id('lead'));
        self::assertSame([], $desk->tickets->agents($chat->id));
        $desk->helpdesk->assign($chat->id, Desk::id('agent-1'), Desk::id('lead'));
        $desk->helpdesk->move($chat->id, Desk::queue('tech'));

        self::assertSame(['host', 'visitor-1'], $desk->participants($chat->id));
    }

    public function testARequesterWhoIsAnAgentStaysInTheirRequest(): void
    {
        $desk = new Desk(['billing', 'tech']);
        $id = $desk->open('ada');
        $desk->conversations->leave($id, Desk::id('ada'));

        $desk->helpdesk->assign($id, Desk::id('ada'), Desk::id('ada'));
        self::assertSame([], $desk->tickets->agents($id));

        self::assertSame(1, $desk->helpdesk->releaseAgent(Desk::id('ada')));
        self::assertNull($desk->tickets->find($id)?->assignee());
        self::assertSame(['ada'], $desk->participants($id));
    }

    public function testAnAssignmentThatFailsTakesOutOnlyWhoItBroughtIn(): void
    {
        $desk = new Desk();
        $chat = $desk->conversations->startGroup(Desk::id('visitor-1'), [Desk::id('host')], null, 'Hello');
        $desk->helpdesk->adopt($chat->id, Desk::id('visitor-1'), Desk::queue('billing'));
        $desk->conversations->leave($chat->id, Desk::id('visitor-1'));

        foreach (['host', 'visitor-1'] as $assignee) {
            $desk->connection->update('phil_helpdesk_ticket', ['queue' => 'billing'], ['conversation_id' => $chat->id->value]);
            $helpdesk = $desk->racing(static fn (): int|string => $desk->connection->update('phil_helpdesk_ticket', ['queue' => 'tech'], ['conversation_id' => $chat->id->value]));

            try {
                $helpdesk->assign($chat->id, Desk::id($assignee), Desk::id('lead'));
                self::fail('A request of another queue was assigned.');
            } catch (TicketNotFound) {
            }
        }

        self::assertSame(['host', 'visitor-1'], $desk->participants($chat->id));
    }

    public function testAnAgentIsReleasedFromARequestAssignedToNobody(): void
    {
        $desk = new Desk();
        $id = $desk->open();
        $desk->helpdesk->reply($id, Desk::id('agent-1'), 'It is mine.');
        $desk->helpdesk->reply($id, Desk::id('agent-2'), 'I help.');
        $desk->helpdesk->assign($id, null, Desk::id('lead'));

        self::assertSame(1, $desk->helpdesk->releaseAgent(Desk::id('agent-2')));
        self::assertSame(['ada'], $desk->participants($id));
    }

    public function testAnAgentChangesNoRequestThatDoesNotExist(): void
    {
        $this->expectException(TicketNotFound::class);

        new Desk()->helpdesk->apply(ConversationId::generate(), 'resolve');
    }

    public function testAnAgentAFullConversationRefusesIsNotNoted(): void
    {
        $desk = new Desk();
        $others = array_map(static fn (int $n): ParticipantId => Desk::id('guest-'.$n), range(1, 49));
        $chat = $desk->conversations->startGroup(Desk::id('visitor-1'), $others, null, 'Hello');
        $desk->helpdesk->adopt($chat->id, Desk::id('visitor-1'), Desk::queue('billing'));

        try {
            $desk->helpdesk->reply($chat->id, Desk::id('agent-1'), 'Hi');
            self::fail('A full conversation took one more participant.');
        } catch (InvalidConversation) {
        }

        self::assertSame([], $desk->tickets->agents($chat->id));
    }

    public function testAnAgentIsReleasedFromTheQueuesTheyWorkNoMore(): void
    {
        $desk = new Desk(['billing', 'tech']);
        $agent = Desk::id('agent-1');
        $billing = $desk->open('ada', 'billing');
        $tech = $desk->open('bob', 'tech');
        $asked = $desk->open('agent-1', 'billing');
        $desk->helpdesk->reply($billing, Desk::id('agent-2'), 'It is mine.');
        $desk->helpdesk->reply($billing, $agent, 'I help.');
        $desk->helpdesk->assign($tech, $agent, $agent);
        $desk->access->queues = [];
        $desk->clock->modify('+1 minute');

        self::assertSame(1, $desk->helpdesk->releaseAgent($agent, [Desk::queue('billing')]));
        self::assertSame(['ada', 'agent-2'], $desk->participants($billing));
        self::assertSame(['agent-2', '2026-11-13T10:00:00+00:00'], [$desk->tickets->find($billing)?->assignee()?->value, $desk->tickets->find($billing)?->updatedAt()->format(\DATE_ATOM)], 'the request of someone else did not change');
        self::assertSame(['agent-1', 'bob'], $desk->participants($tech));

        self::assertSame(1, $desk->helpdesk->releaseAgent($agent));
        self::assertSame(['bob'], $desk->participants($tech));
        self::assertSame([null, '2026-11-13T10:01:00+00:00'], [$desk->tickets->find($tech)?->assignee(), $desk->tickets->find($tech)?->updatedAt()->format(\DATE_ATOM)]);
        self::assertSame(['agent-1'], $desk->participants($asked), 'their own request stays theirs');
        self::assertSame(0, $desk->helpdesk->releaseAgent($agent));
    }

    public function testAnAssigneeNotedByNoOneIsReleasedToo(): void
    {
        $desk = new Desk();
        $id = $desk->open();
        $desk->helpdesk->assign($id, Desk::id('agent-1'), Desk::id('lead'));
        $desk->tickets->exit($id, Desk::id('agent-1'));

        self::assertSame(1, $desk->helpdesk->releaseAgent(Desk::id('agent-1')));
        self::assertSame(['ada'], $desk->participants($id));
    }

    public function testARequestMovedDuringAReplyKeepsItsQueueAndTheAgentLeaves(): void
    {
        $desk = new Desk(['billing']);
        $id = $desk->open();
        $helpdesk = $desk->racing(static function () use ($desk, $id): void {
            $desk->access->queues = ['billing', 'tech'];
            $desk->helpdesk->move($id, Desk::queue('tech'));
            $desk->tickets->enter($id, Desk::id('agent-1'));
            $desk->conversations->join($id, Desk::id('agent-1'));
            $desk->access->queues = ['billing'];
        });

        $helpdesk->reply($id, Desk::id('agent-1'), 'Looking into it.');

        $ticket = $desk->tickets->find($id);
        self::assertSame(['tech', null, Status::Waiting], [$ticket?->queue()->value, $ticket?->assignee(), $ticket?->status()]);
        self::assertSame(['ada'], $desk->participants($id));
        self::assertSame([], $desk->events->of(TicketAssigned::class));
        self::assertSame(['My invoice is wrong', 'Looking into it.'], array_map(static fn (Message $message): ?string => $message->body, $desk->conversations->messages($id, 5)));
    }

    public function testAnAgentChangesNoRequestThatJustLeftTheirQueue(): void
    {
        foreach ([
            static fn (Helpdesk $helpdesk, ConversationId $id) => $helpdesk->assign($id, Desk::id('agent-1'), Desk::id('agent-1')),
            static fn (Helpdesk $helpdesk, ConversationId $id) => $helpdesk->assign($id, null, Desk::id('agent-1')),
            static fn (Helpdesk $helpdesk, ConversationId $id) => $helpdesk->apply($id, 'resolve'),
            static fn (Helpdesk $helpdesk, ConversationId $id) => $helpdesk->move($id, Desk::queue('billing')),
        ] as $call) {
            $desk = new Desk(['billing']);
            $id = $desk->open();
            $helpdesk = $desk->racing(static fn (): int|string => $desk->connection->update('phil_helpdesk_ticket', ['queue' => 'tech'], ['conversation_id' => $id->value]));

            try {
                $call($helpdesk, $id);
                self::fail('A request of another queue was changed.');
            } catch (TicketNotFound) {
            }

            $ticket = $desk->tickets->find($id);
            self::assertSame(['tech', null, Status::New], [$ticket?->queue()->value, $ticket?->assignee(), $ticket?->status()]);
            self::assertSame(['ada'], $desk->participants($id), 'the agent brought in is taken out');
            self::assertSame([], $desk->events->of(TicketAssigned::class));
        }
    }

    /**
     * @return array{?string, string}
     */
    private function lastAssigned(Desk $desk): array
    {
        $events = $desk->events->of(TicketAssigned::class);
        $last = array_last($events);
        self::assertInstanceOf(TicketAssigned::class, $last);

        return [$last->assignee, $last->by];
    }
}
