<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Tests\Unit\Fixture;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\ConversationBundle\Application\Conversations;
use Phil\ConversationBundle\Application\Reception;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;
use Phil\ConversationBundle\Infrastructure\Doctrine\ConversationTables;
use Phil\ConversationBundle\Infrastructure\Doctrine\DbalConversationRepository;
use Phil\ConversationBundle\Infrastructure\Doctrine\DbalReceptionRepository;
use Phil\ConversationBundle\Infrastructure\KeyManagement\KeyManagementMessageSealer;
use Phil\ConversationBundle\Infrastructure\UserBlocks\UserBlocksInteractions;
use Phil\HelpdeskBundle\Application\Contract\QueueAccess;
use Phil\HelpdeskBundle\Application\Helpdesk;
use Phil\HelpdeskBundle\Application\NoCannedReplies;
use Phil\HelpdeskBundle\Application\Queue;
use Phil\HelpdeskBundle\Application\Queues;
use Phil\HelpdeskBundle\Infrastructure\Doctrine\DbalMailThreadRepository;
use Phil\HelpdeskBundle\Infrastructure\Doctrine\DbalTicketRepository;
use Phil\HelpdeskBundle\Infrastructure\Doctrine\HelpdeskTables;
use Phil\InboundMailBundle\Infrastructure\Helpdesk\RequesterDirectoryInterface;
use Phil\UserBlocks\InMemoryUserBlocksStore;
use Phil\UserBlocks\UserBlocks;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\KeyManagement\KeyLoader\InMemoryKeyLoader;
use Symfony\Component\KeyManagement\Local\SodiumKms;

/**
 * phil/helpdesk-bundle over SQLite in memory, with the store of its mails, the queues `support` and `billing`, a mock
 * clock, a directory of requesters by address, and the dispatcher given.
 */
final readonly class Desk implements RequesterDirectoryInterface
{
    public MockClock $clock;

    public Conversations $conversations;

    public DbalTicketRepository $tickets;

    public Helpdesk $helpdesk;

    /**
     * @param array<string, string> $requesters the participants by address
     * @param bool                  $notesMails without it, the help desk files a mail as often as it is asked to
     */
    public function __construct(
        private array $requesters = ['ada@example.org' => 'ada', 'bob@example.org' => 'bob'],
        ?EventDispatcherInterface $dispatcher = null,
        bool $notesMails = true,
    ) {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (HelpdeskTables::configure(ConversationTables::configure(Schema::editor()->create()), $connection->getDatabasePlatform())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        $this->clock = new MockClock('2026-12-04 10:00:00 UTC');
        $this->tickets = new DbalTicketRepository($connection);
        $sealer = new KeyManagementMessageSealer(new SodiumKms(new InMemoryKeyLoader(['k1' => str_repeat('k', 32)])), 'k1');
        $this->conversations = new Conversations(new DbalConversationRepository($connection, $sealer), new Reception(new DbalReceptionRepository($connection), new UserBlocksInteractions(new UserBlocks(new InMemoryUserBlocksStore(), $this->clock))), $this->clock, $dispatcher);
        $queues = Queues::fromDeclarations([
            'support' => ['label' => 'queue.support', 'roles' => ['ROLE_SUPPORT']],
            'billing' => ['label' => 'queue.billing', 'roles' => ['ROLE_BILLING']],
        ]);
        $access = new class implements QueueAccess {
            #[Override]
            public function mayWork(Queue $queue): bool
            {
                return true;
            }
        };
        $this->helpdesk = new Helpdesk($this->tickets, $this->conversations, $queues, $access, $this->clock, new NoCannedReplies(), $dispatcher, mails: $notesMails ? new DbalMailThreadRepository($connection) : null);
    }

    #[Override]
    public function requester(string $address): ?ParticipantId
    {
        return isset($this->requesters[$address]) ? ParticipantId::fromString($this->requesters[$address]) : null;
    }
}
