<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application;

use Phil\ActivitypubBundle\Application\Event\ActivityReceived;
use Phil\ActivitypubBundle\Application\Event\ReplyReceived;
use Phil\ActivitypubBundle\Domain\ActivityType;
use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Note;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Reads the replies among the activities received, and hands those to an address of the site to the listeners of
 * ReplyReceived.
 */
final readonly class Replies
{
    /** @var list<string> */
    private array $hosts;

    /**
     * @param list<string> $hosts the hosts of the site
     */
    public function __construct(
        private EventDispatcherInterface $dispatcher,
        private ClockInterface $clock,
        array $hosts,
    ) {
        $this->hosts = array_map(strtolower(...), $hosts);
    }

    public function __invoke(ActivityReceived $event): void
    {
        try {
            $note = Note::fromActivity($event->activity, $this->clock->now());
        } catch (InvalidDocument) {
            // Malformed, or speaking for another than its sender: the listeners of ActivityReceived still have it whole.
            return;
        }

        if ($note?->inReplyTo instanceof Address && \in_array($note->inReplyTo->host, $this->hosts, true)) {
            $this->dispatcher->dispatch(new ReplyReceived($note, $note->inReplyTo, $event->sender, ActivityType::Update === $event->activity->type));
        }
    }
}
