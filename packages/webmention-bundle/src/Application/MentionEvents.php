<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Application;

use Phil\WebmentionBundle\Application\Event\MentionHeld;
use Phil\WebmentionBundle\Application\Event\MentionShown;
use Phil\WebmentionBundle\Application\Event\MentionWithdrawn;
use Phil\WebmentionBundle\Domain\Mention;
use Phil\WebmentionBundle\Domain\MentionStatus;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * What a change of a mention tells the application, only when its status crosses a line: it starts waiting for a
 * moderator, it becomes shown, it stops being shown. A verification that changes nothing of that tells nothing, so a
 * mention sent again is never queued twice.
 */
final readonly class MentionEvents
{
    public function __construct(
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * @param ?Mention $before the mention as it was, null when it is new
     * @param ?Mention $after  the mention as it is now, null when it was erased
     *
     * @return list<MentionHeld|MentionShown|MentionWithdrawn>
     */
    public static function between(?Mention $before, ?Mention $after): array
    {
        $wasShown = true === $before?->status->isShown();
        $isShown = true === $after?->status->isShown();
        $events = [];

        if ($before instanceof Mention && !$isShown && $before->status->isShown()) {
            $events[] = new MentionWithdrawn($before);
        }

        if ($after instanceof Mention && MentionStatus::Held === $after->status && MentionStatus::Held !== $before?->status) {
            $events[] = new MentionHeld($after);
        }

        if ($after instanceof Mention && !$wasShown && $after->status->isShown()) {
            $events[] = new MentionShown($after);
        }

        return $events;
    }

    public function dispatch(?Mention $before, ?Mention $after): void
    {
        if (!$this->events instanceof EventDispatcherInterface) {
            return;
        }

        foreach (self::between($before, $after) as $event) {
            $this->events->dispatch($event);
        }
    }
}
