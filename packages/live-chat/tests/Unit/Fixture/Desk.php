<?php

declare(strict_types=1);

namespace Phil\LiveChat\Tests\Unit\Fixture;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Phil\ConversationBundle\Application\Contract\WritingGuard;
use Phil\ConversationBundle\Application\ConversationLimits;
use Phil\ConversationBundle\Application\Conversations;
use Phil\ConversationBundle\Application\Reception;
use Phil\ConversationBundle\Infrastructure\Doctrine\ConversationTables;
use Phil\ConversationBundle\Infrastructure\Doctrine\DbalConversationRepository;
use Phil\ConversationBundle\Infrastructure\Doctrine\DbalReceptionRepository;
use Phil\ConversationBundle\Infrastructure\UserBlocks\UserBlocksInteractions;
use Phil\LiveChat\Contract\LiveChatStoreInterface;
use Phil\LiveChat\InMemoryLiveChatStore;
use Phil\LiveChat\LiveChat;
use Phil\LiveChat\LiveChatLimits;
use Phil\UserBlocks\InMemoryUserBlocksStore;
use Phil\UserBlocks\UserBlocks;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Clock\MockClock;

/**
 * The live chat over the conversations of the bundle in SQLite memory, its texts kept plain: a mock clock, recording
 * events, mailer and hand-off, and an availability the test switches.
 */
final readonly class Desk
{
    public Connection $connection;

    public MockClock $clock;

    public RecordingEvents $events;

    public RecordingMailer $mailer;

    public RecordingHandoff $handoff;

    public SwitchedAvailability $availability;

    public Conversations $conversations;

    public LiveChat $chat;

    /**
     * @param list<WritingGuard> $guards
     */
    public function __construct(
        public LiveChatStoreInterface $store = new InMemoryLiveChatStore(),
        LiveChatLimits $limits = new LiveChatLimits(),
        bool $withMailer = true,
        ConversationLimits $conversationLimits = new ConversationLimits(),
        bool $withEvents = true,
        ?Connection $connection = null,
        ?EventDispatcherInterface $dispatcher = null,
        array $guards = [],
    ) {
        $this->connection = $connection ?? DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (ConversationTables::configure(Schema::editor()->create())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }

        $this->clock = new MockClock('2026-12-05 10:00:00 UTC');
        $this->events = new RecordingEvents();
        $this->mailer = new RecordingMailer();
        $this->handoff = new RecordingHandoff();
        $this->availability = new SwitchedAvailability();
        $this->conversations = new Conversations(
            new DbalConversationRepository($this->connection, new PlainSealer()),
            new Reception(new DbalReceptionRepository($this->connection), new UserBlocksInteractions(new UserBlocks(new InMemoryUserBlocksStore(), $this->clock))),
            $this->clock,
            $dispatcher,
            $conversationLimits,
            $guards,
        );
        $this->chat = new LiveChat(
            $this->conversations,
            $store,
            $this->clock,
            $this->availability,
            $this->handoff,
            $withMailer ? $this->mailer : null,
            $withEvents ? $this->events : null,
            $limits,
        );
    }
}
