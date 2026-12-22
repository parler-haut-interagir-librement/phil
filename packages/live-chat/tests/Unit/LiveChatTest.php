<?php

declare(strict_types=1);

namespace Phil\LiveChat\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use Phil\ConversationBundle\Application\ConversationLimits;
use Phil\ConversationBundle\Domain\Exception\InvalidConversation;
use Phil\ConversationBundle\Domain\Exception\InvalidParticipant;
use Phil\ConversationBundle\Domain\Exception\NotAParticipant;
use Phil\ConversationBundle\Domain\Model\Message;
use Phil\ConversationBundle\Domain\Model\Participation;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;
use Phil\LiveChat\AlwaysAvailable;
use Phil\LiveChat\Chat;
use Phil\LiveChat\ChatStatus;
use Phil\LiveChat\Event\ChatClosed;
use Phil\LiveChat\Event\ChatRequested;
use Phil\LiveChat\Event\ChatTaken;
use Phil\LiveChat\Event\ChatTransferred;
use Phil\LiveChat\Event\TranscriptSent;
use Phil\LiveChat\Exception\AgentAtCapacity;
use Phil\LiveChat\Exception\ChatAlreadyTaken;
use Phil\LiveChat\Exception\ChatChanged;
use Phil\LiveChat\Exception\ChatNotFound;
use Phil\LiveChat\Exception\ChatNotOpen;
use Phil\LiveChat\Exception\InvalidAgent;
use Phil\LiveChat\Exception\InvalidVisitor;
use Phil\LiveChat\Exception\NotAssigned;
use Phil\LiveChat\Exception\QueueFull;
use Phil\LiveChat\Exception\TranscriptLimitReached;
use Phil\LiveChat\InMemoryLiveChatStore;
use Phil\LiveChat\KeepInQueue;
use Phil\LiveChat\LiveChat;
use Phil\LiveChat\LiveChatLimits;
use Phil\LiveChat\Speaker;
use Phil\LiveChat\Tests\Unit\Fixture\Desk;
use Phil\LiveChat\Tests\Unit\Fixture\RacingStore;
use Phil\LiveChat\Transcript;
use Phil\LiveChat\TranscriptLine;
use Phil\LiveChat\VisitorPass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(LiveChat::class)]
#[CoversClass(Chat::class)]
#[CoversClass(ChatStatus::class)]
#[CoversClass(VisitorPass::class)]
#[CoversClass(Transcript::class)]
#[CoversClass(TranscriptLine::class)]
#[CoversClass(AlwaysAvailable::class)]
#[CoversClass(KeepInQueue::class)]
#[CoversClass(ChatRequested::class)]
#[CoversClass(ChatTaken::class)]
#[CoversClass(ChatTransferred::class)]
#[CoversClass(ChatClosed::class)]
#[CoversClass(TranscriptSent::class)]
#[CoversClass(AgentAtCapacity::class)]
#[CoversClass(ChatAlreadyTaken::class)]
#[CoversClass(ChatChanged::class)]
#[CoversClass(ChatNotFound::class)]
#[CoversClass(ChatNotOpen::class)]
#[CoversClass(InvalidAgent::class)]
#[CoversClass(InvalidVisitor::class)]
#[CoversClass(NotAssigned::class)]
#[CoversClass(QueueFull::class)]
#[CoversClass(TranscriptLimitReached::class)]
final class LiveChatTest extends TestCase
{
    private Desk $desk;

    private LiveChat $chat;

    protected function setUp(): void
    {
        $this->desk = new Desk();
        $this->chat = $this->desk->chat;
    }

    public function testAVisitorOpensAChatThatWaitsInTheQueue(): void
    {
        $pass = $this->chat->start('Hello, is the shop open on Sunday?', "  Ada\t Lovelace ");

        self::assertMatchesRegularExpression('/^visitor-[0-9A-HJKMNP-TV-Z]{26}$/D', $pass->visitor);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/D', $pass->token);

        $chat = $this->chat->visitorChat($pass->chat, $pass->token);
        self::assertSame($pass->chat, $chat->id->value);
        self::assertSame($pass->visitor, $chat->visitor->value);
        self::assertSame('Ada Lovelace', $chat->visitorName);
        self::assertSame(ChatStatus::Waiting, $chat->status);
        self::assertNull($chat->agent);
        self::assertSame(hash('sha256', $pass->token), $chat->tokenHash);
        self::assertSame('2026-12-05 10:00:00', $chat->startedAt->format('Y-m-d H:i:s'));
        self::assertEquals($chat->startedAt, $chat->lastActivityAt);
        self::assertNull($chat->closedAt);
        self::assertSame(0, $chat->transcriptsSent);
        self::assertSame(1, $chat->version);
        self::assertTrue($chat->isOpen());

        self::assertEquals([$chat], $this->chat->queue());
        self::assertEquals([new ChatRequested($pass->chat, $pass->visitor, false)], $this->desk->events->events);
        self::assertSame([], $this->desk->handoff->chats);

        $conversation = $this->desk->conversations->conversation(ConversationId::fromString($pass->chat));
        self::assertNotNull($conversation);
        self::assertNull($conversation->subject());
        $messages = $this->chat->visitorThread($pass->chat, $pass->token);
        self::assertCount(1, $messages);
        self::assertSame('Hello, is the shop open on Sunday?', $messages[0]->body);
        self::assertSame($pass->visitor, $messages[0]->author?->value);
    }

    public function testEachChatHasItsOwnVisitorAndToken(): void
    {
        $one = $this->chat->start('One');
        $two = $this->chat->start('Two', '   ', 'Billing');

        self::assertNotSame($one->visitor, $two->visitor);
        self::assertNotSame($one->token, $two->token);
        self::assertNull($this->chat->chat($two->chat)->visitorName);
        self::assertSame('Billing', $this->desk->conversations->conversation(ConversationId::fromString($two->chat))?->subject());
    }

    public function testTheQueueIsBounded(): void
    {
        $chat = new Desk(limits: new LiveChatLimits(queueSize: 2))->chat;
        $chat->start('One');
        $chat->start('Two');

        $this->expectException(QueueFull::class);
        $this->expectExceptionMessageIs('2 chats wait for an agent, the most the queue holds.');

        $chat->start('Three');
    }

    public function testATakenChatLeavesRoomInTheQueue(): void
    {
        $desk = new Desk(limits: new LiveChatLimits(queueSize: 1));
        $pass = $desk->chat->start('One');
        $desk->chat->take($pass->chat, 'agent-1');

        $desk->chat->start('Two');

        self::assertCount(1, $desk->chat->queue());
    }

    public function testATooLongNameIsRefusedBeforeAnything(): void
    {
        try {
            $this->chat->start('Hello', str_repeat('a', 81));
            self::fail('The name was taken.');
        } catch (InvalidVisitor $invalidVisitor) {
            self::assertSame('A visitor name holds at most 80 characters.', $invalidVisitor->getMessage());
        }

        self::assertSame([], $this->chat->queue());
        self::assertSame([], $this->desk->events->events);
    }

    public function testTheConversationBundleRefusesAnEmptyMessage(): void
    {
        $this->expectException(InvalidConversation::class);

        $this->chat->start('   ');
    }

    public function testAChatOpenedWhileNobodyAnswersIsHandedOffAndQueued(): void
    {
        $this->desk->availability->available = false;

        self::assertFalse($this->chat->isAvailable());

        $pass = $this->chat->start('Are you there?');
        $chat = $this->chat->chat($pass->chat);

        self::assertSame(ChatStatus::Offline, $chat->status);
        self::assertEquals([$chat], $this->desk->handoff->chats);
        self::assertEquals([new ChatRequested($pass->chat, $pass->visitor, true)], $this->desk->events->events);
        self::assertEquals([$chat], $this->chat->queue());
        self::assertSame('2026-12-05 10:00:00', $this->desk->availability->asked[0]->format('Y-m-d H:i:s'));

        $taken = $this->chat->take($pass->chat, 'agent-1');
        self::assertSame(ChatStatus::Active, $taken->status);
    }

    public function testTheDefaultsAlwaysAnswerAndKeepOfflineChatsQueued(): void
    {
        self::assertTrue(new AlwaysAvailable()->isAvailableAt(new MockClock()->now()));

        $desk = new Desk();
        $chat = new LiveChat($desk->conversations, new InMemoryLiveChatStore(), $desk->clock);

        self::assertTrue($chat->isAvailable());
        $pass = $chat->start('Hello');
        self::assertSame(ChatStatus::Waiting, $chat->chat($pass->chat)->status);

        new KeepInQueue()->handOff($chat->chat($pass->chat));
        self::assertCount(1, $chat->queue());
    }

    public function testAWrongTokenOrIdentifierReadsAsNoChat(): void
    {
        $pass = $this->chat->start('Hello');
        $other = $this->chat->start('Hello');

        foreach ([[$pass->chat, $other->token], [$pass->chat, ''], ['not-a-uuid', $pass->token], [ConversationId::generate()->value, $pass->token]] as [$id, $token]) {
            try {
                $this->chat->visitorChat($id, $token);
                self::fail('A chat was found.');
            } catch (ChatNotFound $chatNotFound) {
                self::assertSame('No chat matches this identifier and this token.', $chatNotFound->getMessage());
            }
        }

        $this->expectException(ChatNotFound::class);

        $this->chat->chat('not-a-uuid');
    }

    public function testTheVisitorAndTheAgentTalk(): void
    {
        $pass = $this->chat->start('Hello');
        $taken = $this->chat->take($pass->chat, 'agent-1');

        self::assertSame(ChatStatus::Active, $taken->status);
        self::assertSame('agent-1', $taken->agent?->value);
        self::assertSame(2, $taken->version);
        self::assertEquals([new ChatRequested($pass->chat, $pass->visitor, false), new ChatTaken($pass->chat, 'agent-1')], $this->desk->events->events);
        self::assertSame([], $this->chat->queue());
        self::assertEquals([$taken], $this->chat->activeOf('agent-1'));

        $this->desk->clock->sleep(60);
        $reply = $this->chat->agentSay($pass->chat, 'agent-1', 'Hi! How can I help?');
        self::assertSame('agent-1', $reply->author?->value);
        self::assertSame('2026-12-05 10:01:00', $this->chat->chat($pass->chat)->lastActivityAt->format('Y-m-d H:i:s'));

        $this->desk->clock->sleep(60);
        $said = $this->chat->visitorSay($pass->chat, $pass->token, 'Is the shop open on Sunday?');
        self::assertSame($pass->visitor, $said->author?->value);
        self::assertSame('2026-12-05 10:02:00', $this->chat->chat($pass->chat)->lastActivityAt->format('Y-m-d H:i:s'));

        $thread = $this->chat->visitorThread($pass->chat, $pass->token);
        self::assertSame(['Hello', 'Hi! How can I help?', 'Is the shop open on Sunday?'], array_map(static fn (Message $message): ?string => $message->body, $thread));
        self::assertSame(['Is the shop open on Sunday?'], array_map(static fn (Message $message): ?string => $message->body, $this->chat->visitorThread($pass->chat, $pass->token, 1)));
        self::assertSame(['Hello'], array_map(static fn (Message $message): ?string => $message->body, $this->chat->visitorThread($pass->chat, $pass->token, 5, 2)));
    }

    public function testTakingAChatOneHoldsDoesNothing(): void
    {
        $pass = $this->chat->start('Hello');
        $taken = $this->chat->take($pass->chat, 'agent-1');

        self::assertSame($taken->version, $this->chat->take($pass->chat, 'agent-1')->version);
        self::assertCount(1, $this->desk->events->of(ChatTaken::class));
    }

    public function testAnotherAgentCannotTakeATakenChat(): void
    {
        $pass = $this->chat->start('Hello');
        $this->chat->take($pass->chat, 'agent-1');

        $this->expectException(ChatAlreadyTaken::class);
        $this->expectExceptionMessageIs(\sprintf('The chat "%s" is already taken by another agent.', $pass->chat));

        $this->chat->take($pass->chat, 'agent-2');
    }

    public function testTheLoserOfARaceToTakeAChatIsTold(): void
    {
        $desk = new Desk();
        $pass = $desk->chat->start('Hello');
        $rival = $desk->store->find(ConversationId::fromString($pass->chat))?->takenBy(ParticipantId::fromString('agent-2'), $desk->clock->now());
        self::assertInstanceOf(Chat::class, $rival);

        $store = new RacingStore(1, $rival);
        $store->insert($desk->store->find(ConversationId::fromString($pass->chat)) ?? throw new LogicException());

        $racing = new LiveChat($desk->conversations, $store, $desk->clock);

        try {
            $racing->take($pass->chat, 'agent-1');
            self::fail('Both agents took the chat.');
        } catch (ChatAlreadyTaken) {
        }

        self::assertSame('agent-2', $store->find(ConversationId::fromString($pass->chat))?->agent?->value);
        self::assertSame(1, $store->updates);
    }

    public function testAChangeIsTriedAgainThenGivenUp(): void
    {
        $desk = new Desk();
        $pass = $desk->chat->start('Hello');
        $kept = $desk->store->find(ConversationId::fromString($pass->chat)) ?? throw new LogicException();

        $store = new RacingStore(2);
        $store->insert($kept);

        $racing = new LiveChat($desk->conversations, $store, $desk->clock);
        self::assertSame('agent-1', $racing->take($pass->chat, 'agent-1')->agent?->value);
        self::assertSame(3, $store->updates);

        $store = new RacingStore(3);
        $store->insert($kept);

        $racing = new LiveChat($desk->conversations, $store, $desk->clock);

        try {
            $racing->take($pass->chat, 'agent-3');
            self::fail('The change was kept.');
        } catch (ChatChanged $chatChanged) {
            self::assertSame(\sprintf('The chat "%s" kept changing while it was being changed: try again.', $pass->chat), $chatChanged->getMessage());
        }

        self::assertSame(3, $store->updates);
        self::assertSame(ChatStatus::Waiting, $store->find($kept->id)?->status);
    }

    public function testAnAgentAnswersABoundedNumberOfChats(): void
    {
        $desk = new Desk(limits: new LiveChatLimits(agentChats: 2));
        $one = $desk->chat->start('One');
        $two = $desk->chat->start('Two');
        $three = $desk->chat->start('Three');
        $desk->chat->take($one->chat, 'agent-1');
        $desk->chat->take($two->chat, 'agent-1');

        try {
            $desk->chat->take($three->chat, 'agent-1');
            self::fail('The agent took a third chat.');
        } catch (AgentAtCapacity $agentAtCapacity) {
            self::assertSame('The agent already answers 2 chats, the most one agent answers at once.', $agentAtCapacity->getMessage());
        }

        $desk->chat->close($one->chat, 'agent-1');
        self::assertSame('agent-1', $desk->chat->take($three->chat, 'agent-1')->agent?->value);
    }

    public function testAnAgentIsNeverNamedLikeAVisitor(): void
    {
        $pass = $this->chat->start('Hello');

        try {
            $this->chat->take($pass->chat, $pass->visitor);
            self::fail('A visitor took the chat.');
        } catch (InvalidAgent $invalidAgent) {
            self::assertSame('An agent identifier never starts with "visitor-", the prefix of the visitors.', $invalidAgent->getMessage());
        }

        $this->expectException(InvalidParticipant::class);

        $this->chat->activeOf('agent@example.com');
    }

    public function testOnlyTheAgentWhoHoldsAChatWritesInIt(): void
    {
        $pass = $this->chat->start('Hello');

        try {
            $this->chat->agentSay($pass->chat, 'agent-1', 'Hi');
            self::fail('An agent wrote in a waiting chat.');
        } catch (ChatNotOpen $chatNotOpen) {
            self::assertSame(\sprintf('The chat "%s" waits for an agent: take it first.', $pass->chat), $chatNotOpen->getMessage());
        }

        $this->chat->take($pass->chat, 'agent-1');

        try {
            $this->chat->agentSay($pass->chat, 'agent-2', 'Hi');
            self::fail('Another agent wrote.');
        } catch (NotAssigned $notAssigned) {
            self::assertSame(\sprintf('The chat "%s" is assigned to another agent.', $pass->chat), $notAssigned->getMessage());
        }

        $this->chat->close($pass->chat, 'agent-1');

        try {
            $this->chat->agentSay($pass->chat, 'agent-1', 'Hi');
            self::fail('An agent wrote in a closed chat.');
        } catch (ChatNotOpen $chatNotOpen) {
            self::assertSame(\sprintf('The chat "%s" is closed.', $pass->chat), $chatNotOpen->getMessage());
        }

        self::assertCount(1, $this->chat->visitorThread($pass->chat, $pass->token));
    }

    public function testAChatIsTransferredToAnotherAgent(): void
    {
        $pass = $this->chat->start('Hello');
        $this->chat->take($pass->chat, 'agent-1');
        $this->desk->clock->sleep(30);

        $transferred = $this->chat->transfer($pass->chat, 'agent-1', 'agent-2');

        self::assertSame('agent-2', $transferred->agent?->value);
        self::assertSame(ChatStatus::Active, $transferred->status);
        self::assertSame(3, $transferred->version);
        self::assertSame('2026-12-05 10:00:30', $transferred->lastActivityAt->format('Y-m-d H:i:s'));
        self::assertEquals([new ChatTransferred($pass->chat, 'agent-1', 'agent-2')], $this->desk->events->of(ChatTransferred::class));
        self::assertSame([], $this->chat->activeOf('agent-1'));
        self::assertEquals([$transferred], $this->chat->activeOf('agent-2'));

        $active = array_values(array_filter(
            $this->desk->conversations->participants($transferred->id),
            static fn (Participation $participation): bool => $participation->isActive(),
        ));
        self::assertSame([$pass->visitor, 'agent-2'], array_map(static fn (Participation $participation): string => $participation->participant->value, $active));

        $this->chat->agentSay($pass->chat, 'agent-2', 'I take it from here.');

        try {
            $this->chat->agentSay($pass->chat, 'agent-1', 'Me too.');
            self::fail('The first agent still wrote.');
        } catch (NotAssigned) {
        }

        $back = $this->chat->transfer($pass->chat, 'agent-2', 'agent-1');
        self::assertSame('agent-1', $back->agent?->value);
        $this->chat->agentSay($pass->chat, 'agent-1', 'Back again.');
    }

    public function testATransferIsChecked(): void
    {
        $desk = new Desk(limits: new LiveChatLimits(agentChats: 1));
        $one = $desk->chat->start('One');
        $two = $desk->chat->start('Two');
        $desk->chat->take($one->chat, 'agent-1');
        $desk->chat->take($two->chat, 'agent-2');

        try {
            $desk->chat->transfer($one->chat, 'agent-1', 'agent-1');
            self::fail('A chat went to its own agent.');
        } catch (InvalidAgent $invalidAgent) {
            self::assertSame('A chat is transferred to another agent than the one who holds it.', $invalidAgent->getMessage());
        }

        try {
            $desk->chat->transfer($one->chat, 'agent-3', 'agent-4');
            self::fail('Another agent handed the chat.');
        } catch (NotAssigned) {
        }

        try {
            $desk->chat->transfer($one->chat, 'agent-1', 'agent-2');
            self::fail('A busy agent received a chat.');
        } catch (AgentAtCapacity) {
        }

        self::assertSame('agent-1', $desk->chat->chat($one->chat)->agent?->value);
        self::assertSame([], $desk->events->of(ChatTransferred::class));
    }

    public function testATransferRacingAnotherChangeIsCheckedAgain(): void
    {
        $desk = new Desk();
        $pass = $desk->chat->start('Hello');
        $desk->chat->take($pass->chat, 'agent-1');
        $kept = $desk->store->find(ConversationId::fromString($pass->chat)) ?? throw new LogicException();

        $store = new RacingStore(1, $kept->takenBy(ParticipantId::fromString('agent-9'), $desk->clock->now()));
        $store->insert($kept);

        $racing = new LiveChat($desk->conversations, $store, $desk->clock);

        $this->expectException(NotAssigned::class);

        $racing->transfer($pass->chat, 'agent-1', 'agent-2');
    }

    public function testTheAgentClosesAChat(): void
    {
        $pass = $this->chat->start('Hello');
        $this->chat->take($pass->chat, 'agent-1');
        $this->desk->clock->sleep(90);

        $closed = $this->chat->close($pass->chat, 'agent-1');

        self::assertSame(ChatStatus::Closed, $closed->status);
        self::assertFalse($closed->isOpen());
        self::assertSame('agent-1', $closed->agent?->value);
        self::assertSame('2026-12-05 10:01:30', $closed->closedAt?->format('Y-m-d H:i:s'));
        self::assertSame('2026-12-05 10:00:00', $closed->lastActivityAt->format('Y-m-d H:i:s'));
        self::assertEquals([new ChatClosed($pass->chat, 'agent')], $this->desk->events->of(ChatClosed::class));
        self::assertSame([], $this->chat->activeOf('agent-1'));

        try {
            $this->desk->conversations->reply($closed->id, ParticipantId::fromString('agent-1'), 'Still here?');
            self::fail('The agent stayed in the conversation.');
        } catch (NotAParticipant) {
        }

        self::assertCount(1, $this->chat->visitorThread($pass->chat, $pass->token));

        try {
            $this->chat->visitorSay($pass->chat, $pass->token, 'Wait!');
            self::fail('The visitor wrote in a closed chat.');
        } catch (ChatNotOpen $chatNotOpen) {
            self::assertSame(\sprintf('The chat "%s" is closed.', $pass->chat), $chatNotOpen->getMessage());
        }

        try {
            $this->chat->take($pass->chat, 'agent-1');
            self::fail('A closed chat was taken again.');
        } catch (ChatNotOpen) {
        }

        $this->expectException(ChatNotOpen::class);

        $this->chat->take($pass->chat, 'agent-2');
    }

    public function testTheVisitorClosesTheirChat(): void
    {
        $pass = $this->chat->start('Hello');

        $this->chat->visitorClose($pass->chat, $pass->token);
        $this->chat->visitorClose($pass->chat, $pass->token);

        self::assertSame(ChatStatus::Closed, $this->chat->chat($pass->chat)->status);
        self::assertSame(2, $this->chat->chat($pass->chat)->version);
        self::assertEquals([new ChatClosed($pass->chat, 'visitor')], $this->desk->events->of(ChatClosed::class));
        self::assertSame([], $this->chat->queue());
    }

    public function testTheVisitorClosesAnAnsweredChatAndTheAgentLeaves(): void
    {
        $pass = $this->chat->start('Hello');
        $this->chat->take($pass->chat, 'agent-1');

        $this->chat->visitorClose($pass->chat, $pass->token);

        self::assertSame([], $this->chat->activeOf('agent-1'));
        $this->expectException(NotAParticipant::class);

        $this->desk->conversations->reply(ConversationId::fromString($pass->chat), ParticipantId::fromString('agent-1'), 'Hello?');
    }

    public function testIdleChatsClose(): void
    {
        $quiet = $this->chat->start('Anyone?');
        $this->desk->clock->sleep(600);
        $busy = $this->chat->start('Hello');
        $this->chat->take($busy->chat, 'agent-1');
        $this->desk->clock->sleep(1200);

        self::assertSame([], $this->chat->closeIdle());

        $this->desk->clock->sleep(1);
        $closed = $this->chat->closeIdle();

        self::assertSame([$quiet->chat], array_map(static fn (Chat $chat): string => $chat->id->value, $closed));
        self::assertSame('2026-12-05 10:30:01', $closed[0]->closedAt?->format('Y-m-d H:i:s'));
        self::assertEquals([new ChatClosed($quiet->chat, 'idle')], $this->desk->events->of(ChatClosed::class));

        $this->chat->agentSay($busy->chat, 'agent-1', 'Still there?');
        $this->desk->clock->sleep(1800);
        self::assertSame([], $this->chat->closeIdle());
        $this->desk->clock->sleep(1);
        self::assertCount(1, $this->chat->closeIdle());
        self::assertSame([], $this->chat->activeOf('agent-1'));
    }

    public function testAnIdleChatWrittenInMeanwhileStaysOpen(): void
    {
        $desk = new Desk();
        $pass = $desk->chat->start('Hello');
        $kept = $desk->store->find(ConversationId::fromString($pass->chat)) ?? throw new LogicException();
        $desk->clock->sleep(1801);

        $store = new RacingStore(1, $kept->touched($desk->clock->now()));
        $store->insert($kept);

        $racing = new LiveChat($desk->conversations, $store, $desk->clock, events: $desk->events);

        self::assertSame([], $racing->closeIdle());
        self::assertTrue($store->find($kept->id)?->isOpen());
        self::assertSame([], $desk->events->of(ChatClosed::class));
    }

    public function testAnIdleChatClosedMeanwhileIsLeftAlone(): void
    {
        $desk = new Desk();
        $pass = $desk->chat->start('Hello');
        $kept = $desk->store->find(ConversationId::fromString($pass->chat)) ?? throw new LogicException();
        $desk->clock->sleep(1801);

        $store = new RacingStore(1, $kept->closed($desk->clock->now()));
        $store->insert($kept);

        $racing = new LiveChat($desk->conversations, $store, $desk->clock, events: $desk->events);

        self::assertSame([], $racing->closeIdle());
        self::assertSame([], $desk->events->of(ChatClosed::class));
    }

    public function testSeveralIdleChatsCloseAtOnce(): void
    {
        $one = $this->chat->start('One');
        $two = $this->chat->start('Two');
        $this->desk->clock->sleep(1801);

        self::assertSame([$one->chat, $two->chat], array_map(static fn (Chat $chat): string => $chat->id->value, $this->chat->closeIdle()));
    }

    public function testAChatWrittenInAtTheCutoffIsNotIdle(): void
    {
        $desk = new Desk();
        $pass = $desk->chat->start('Hello');
        $kept = $desk->store->find(ConversationId::fromString($pass->chat)) ?? throw new LogicException();
        $desk->clock->sleep(1801);

        $store = new RacingStore(1, $kept->touched($desk->clock->now()->modify('-1800 seconds')));
        $store->insert($kept);

        $racing = new LiveChat($desk->conversations, $store, $desk->clock);

        self::assertSame([], $racing->closeIdle());
        self::assertTrue($store->find($kept->id)?->isOpen());
    }

    public function testAChatRemovedMeanwhileReadsAsNoChat(): void
    {
        $desk = new Desk();
        $pass = $desk->chat->start('Hello');
        $store = new RacingStore();
        $store->insert($desk->store->find(ConversationId::fromString($pass->chat)) ?? throw new LogicException());
        $store->finds = 1;

        $racing = new LiveChat($desk->conversations, $store, $desk->clock);

        $this->expectException(ChatNotFound::class);

        $racing->take($pass->chat, 'agent-1');
    }

    public function testEverythingWorksWithoutADispatcher(): void
    {
        $desk = new Desk(withEvents: false);
        $pass = $desk->chat->start('Hello');
        $desk->chat->take($pass->chat, 'agent-1');
        $desk->chat->transfer($pass->chat, 'agent-1', 'agent-2');
        $desk->chat->sendTranscript($pass->chat, $pass->token, 'ada@example.com');
        $desk->chat->close($pass->chat, 'agent-2');

        self::assertSame([], $desk->events->events);
        self::assertCount(1, $desk->mailer->sent);
        self::assertSame(ChatStatus::Closed, $desk->chat->chat($pass->chat)->status);
    }

    public function testTheTranscriptReadsEveryPageWhateverTheirSize(): void
    {
        $desk = new Desk(conversationLimits: new ConversationLimits(pageSize: 7));
        $pass = $desk->chat->start('Message 1');

        for ($i = 2; $i <= 30; ++$i) {
            $desk->chat->visitorSay($pass->chat, $pass->token, 'Message '.$i);
        }

        $transcript = $desk->chat->transcript($pass->chat, $pass->token);

        self::assertFalse($transcript->truncated);
        self::assertCount(30, $transcript->lines);
        self::assertSame('Message 1', $transcript->lines[0]->body);
    }

    public function testClosedChatsArePurgedAfterTheirRetention(): void
    {
        $desk = new Desk(limits: new LiveChatLimits(retentionDays: 2));
        $old = $desk->chat->start('Old');
        $open = $desk->chat->start('Open');
        $desk->chat->visitorClose($old->chat, $old->token);

        $desk->clock->sleep(2 * 86_400);
        self::assertSame([], $desk->chat->purge());

        $desk->clock->sleep(1);
        $purged = $desk->chat->purge();

        self::assertSame([$old->chat], array_map(static fn (Chat $chat): string => $chat->id->value, $purged));
        self::assertSame($open->chat, $desk->chat->chat($open->chat)->id->value);
        $this->expectException(ChatNotFound::class);

        $desk->chat->chat($old->chat);
    }

    public function testTheTranscriptHoldsEveryMessageBySpeaker(): void
    {
        $pass = $this->chat->start('Hello');
        $this->chat->take($pass->chat, 'agent-1');
        $this->desk->clock->sleep(60);
        $this->chat->agentSay($pass->chat, 'agent-1', 'Hi!');
        $this->chat->transfer($pass->chat, 'agent-1', 'agent-2');
        $this->chat->agentSay($pass->chat, 'agent-2', 'Bye.');

        $transcript = $this->chat->transcript($pass->chat, $pass->token);

        self::assertSame($pass->chat, $transcript->chat);
        self::assertSame('2026-12-05 10:00:00', $transcript->startedAt->format('Y-m-d H:i:s'));
        self::assertFalse($transcript->truncated);
        self::assertSame([Speaker::Visitor, Speaker::Staff, Speaker::Staff], array_map(static fn (TranscriptLine $line): Speaker => $line->speaker, $transcript->lines));
        self::assertSame(['Hello', 'Hi!', 'Bye.'], array_map(static fn (TranscriptLine $line): ?string => $line->body, $transcript->lines));
        self::assertSame('2026-12-05 10:01:00', $transcript->lines[1]->at->format('Y-m-d H:i:s'));
    }

    public function testTheTranscriptShowsErasedAuthors(): void
    {
        $pass = $this->chat->start('Hello');
        $this->chat->take($pass->chat, 'agent-1');
        $this->chat->agentSay($pass->chat, 'agent-1', 'Hi!');

        $this->desk->connection->executeStatement("UPDATE phil_conversation_message SET author = NULL, body = NULL, body_key = NULL WHERE author = 'agent-1'");

        $lines = $this->chat->transcript($pass->chat, $pass->token)->lines;

        self::assertSame(Speaker::Erased, $lines[1]->speaker);
        self::assertNull($lines[1]->body);
    }

    public function testALongTranscriptKeepsItsLatestMessages(): void
    {
        $desk = new Desk(limits: new LiveChatLimits(transcriptMessages: 60));
        $pass = $desk->chat->start('Message 1');

        for ($i = 2; $i <= 120; ++$i) {
            $desk->chat->visitorSay($pass->chat, $pass->token, 'Message '.$i);
        }

        $transcript = $desk->chat->transcript($pass->chat, $pass->token);

        self::assertTrue($transcript->truncated);
        self::assertCount(60, $transcript->lines);
        self::assertSame('Message 61', $transcript->lines[0]->body);
        self::assertSame('Message 120', $transcript->lines[59]->body);
    }

    #[DataProvider('transcriptSizes')]
    public function testATranscriptAtItsLimitIsWhole(int $messages, int $limit, bool $truncated): void
    {
        $desk = new Desk(limits: new LiveChatLimits(transcriptMessages: $limit));
        $pass = $desk->chat->start('Message 1');

        for ($i = 2; $i <= $messages; ++$i) {
            $desk->chat->visitorSay($pass->chat, $pass->token, 'Message '.$i);
        }

        $transcript = $desk->chat->transcript($pass->chat, $pass->token);

        self::assertSame($truncated, $transcript->truncated);
        self::assertCount(min($messages, $limit), $transcript->lines);
        self::assertSame('Message '.$messages, $transcript->lines[\count($transcript->lines) - 1]->body);
    }

    /**
     * @return iterable<string, array{int, int, bool}>
     */
    public static function transcriptSizes(): iterable
    {
        yield 'exactly one page' => [50, 500, false];
        yield 'one page and one' => [51, 500, false];
        yield 'two pages' => [100, 500, false];
        yield 'at the limit' => [100, 100, false];
        yield 'one past the limit' => [51, 50, true];
    }

    public function testTheTranscriptIsSentToTheAddressGiven(): void
    {
        $pass = $this->chat->start('Hello');

        $this->chat->sendTranscript($pass->chat, $pass->token, 'ada@example.com');

        self::assertCount(1, $this->desk->mailer->sent);
        self::assertSame('ada@example.com', $this->desk->mailer->sent[0][0]);
        self::assertSame(['Hello'], array_map(static fn (TranscriptLine $line): ?string => $line->body, $this->desk->mailer->sent[0][1]->lines));
        self::assertSame(1, $this->chat->chat($pass->chat)->transcriptsSent);
        self::assertEquals([new TranscriptSent($pass->chat)], $this->desk->events->of(TranscriptSent::class));
    }

    public function testTheTranscriptIsSentAFewTimesAtMost(): void
    {
        $desk = new Desk(limits: new LiveChatLimits(transcripts: 2));
        $pass = $desk->chat->start('Hello');
        $desk->chat->sendTranscript($pass->chat, $pass->token, 'ada@example.com');
        $desk->chat->sendTranscript($pass->chat, $pass->token, 'ada@example.com');

        try {
            $desk->chat->sendTranscript($pass->chat, $pass->token, 'ada@example.com');
            self::fail('A third transcript went.');
        } catch (TranscriptLimitReached $transcriptLimitReached) {
            self::assertSame(\sprintf('The transcript of the chat "%s" was sent 2 times, the most it is sent.', $pass->chat), $transcriptLimitReached->getMessage());
        }

        self::assertCount(2, $desk->mailer->sent);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badAddresses(): iterable
    {
        yield 'not an address' => ['ada'];
        yield 'a header injected' => ["ada@example.com\r\nBcc: eve@example.com"];
        yield 'too long' => [str_repeat('a', 64).'@'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 61).'.com'];
    }

    #[DataProvider('badAddresses')]
    public function testABadAddressIsRefused(string $address): void
    {
        $pass = $this->chat->start('Hello');

        try {
            $this->chat->sendTranscript($pass->chat, $pass->token, $address);
            self::fail('The transcript went.');
        } catch (InvalidVisitor $invalidVisitor) {
            self::assertSame('The transcript is sent to one valid email address of at most 254 characters.', $invalidVisitor->getMessage());
            self::assertStringNotContainsString('ada', $invalidVisitor->getMessage());
        }

        self::assertSame([], $this->desk->mailer->sent);
        self::assertSame(0, $this->chat->chat($pass->chat)->transcriptsSent);
    }

    public function testTheLongestAddressIsTaken(): void
    {
        $address = str_repeat('a', 64).'@'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 57).'.com';
        self::assertSame(254, \strlen($address));
        $pass = $this->chat->start('Hello');

        $this->chat->sendTranscript($pass->chat, $pass->token, $address);

        self::assertCount(1, $this->desk->mailer->sent);
    }

    public function testNoTranscriptIsSentWithoutAMailer(): void
    {
        $desk = new Desk(withMailer: false);
        $pass = $desk->chat->start('Hello');

        $this->expectException(InvalidVisitor::class);

        $desk->chat->sendTranscript($pass->chat, $pass->token, 'ada@example.com');
    }

    public function testTheQueueIsReadOldestFirstAndBounded(): void
    {
        $desk = new Desk(limits: new LiveChatLimits(queueSize: 3));
        $first = $desk->chat->start('One');
        $desk->clock->sleep(1);
        $second = $desk->chat->start('Two');
        $desk->clock->sleep(1);
        $desk->chat->start('Three');

        self::assertSame([$first->chat, $second->chat], array_map(static fn (Chat $chat): string => $chat->id->value, $desk->chat->queue(2)));
        self::assertCount(3, $desk->chat->queue());
        self::assertCount(3, $desk->chat->queue(50));
        self::assertCount(1, $desk->chat->queue(0));
        self::assertCount(1, $desk->chat->queue(-4));
    }

    public function testTheVisitorPassHidesItsTokenWhenDumped(): void
    {
        $pass = new VisitorPass('chat', 'visitor-1', 'secret');

        self::assertSame(['chat' => 'chat', 'visitor' => 'visitor-1', 'token' => '***'], $pass->__debugInfo());
        self::assertStringNotContainsString('secret', print_r($pass, true));
    }

    public function testTheStatusesSayWhetherTheyAreQueued(): void
    {
        self::assertTrue(ChatStatus::Waiting->isQueued());
        self::assertTrue(ChatStatus::Offline->isQueued());
        self::assertFalse(ChatStatus::Active->isQueued());
        self::assertFalse(ChatStatus::Closed->isQueued());
    }

    public function testAnIdleChatClosesAfterItsLengthWhenTheClocksGoBack(): void
    {
        $start = new DateTimeImmutable('2026-11-01T01:45:00-04:00')->setTimezone(new DateTimeZone('America/Toronto'));
        $this->desk->clock->modify('@'.$start->getTimestamp());
        $this->chat->start('One');
        $chatAt = fn (int $seconds): LiveChat => new LiveChat($this->desk->conversations, $this->desk->store, new MockClock($start->setTimestamp($start->getTimestamp() + $seconds)), $this->desk->availability, $this->desk->handoff, null, null, new LiveChatLimits());

        self::assertSame([], $chatAt(1_799)->closeIdle());
        self::assertCount(1, $chatAt(1_801)->closeIdle());
    }
}
