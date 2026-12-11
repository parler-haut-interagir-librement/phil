<?php

declare(strict_types=1);

namespace Phil\LiveChat;

use Override;
use Phil\HelpdeskBundle\Application\Helpdesk;
use Phil\HelpdeskBundle\Domain\ValueObject\QueueName;
use Phil\LiveChat\Contract\OfflineHandoffInterface;

/**
 * The hand-off to phil/helpdesk-bundle: an offline chat becomes a request of a queue on its own conversation, nothing
 * copied. The agents of the queue answer it from the help desk, and the visitor reads the answer in the chat.
 */
final readonly class HelpdeskHandoff implements OfflineHandoffInterface
{
    private QueueName $queue;

    /**
     * @param string $queue a queue the help desk declares
     */
    public function __construct(
        private Helpdesk $helpdesk,
        string $queue,
    ) {
        $this->queue = QueueName::fromString($queue);
    }

    #[Override]
    public function handOff(Chat $chat): void
    {
        $this->helpdesk->adopt($chat->id, $chat->visitor, $this->queue);
    }
}
