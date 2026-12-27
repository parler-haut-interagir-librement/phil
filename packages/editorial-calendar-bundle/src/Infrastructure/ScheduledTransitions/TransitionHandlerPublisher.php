<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Infrastructure\ScheduledTransitions;

use Override;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendarBundle\Application\Contract\ContentPublisher;
use Phil\ScheduledTransitionsBundle\Application\TransitionHandler;
use Phil\ScheduledTransitionsBundle\Domain\Exception\NoHandler;

/**
 * Publishes a content through the handlers of phil/scheduled-transitions-bundle, `symfony/workflow` included. A handler
 * is given the content and the transition, not the language of the item.
 */
final readonly class TransitionHandlerPublisher implements ContentPublisher
{
    /**
     * @param iterable<TransitionHandler> $handlers
     */
    public function __construct(
        private iterable $handlers,
        private string $transition = 'publish',
    ) {
    }

    #[Override]
    public function publish(PlannedItem $item): void
    {
        foreach ($this->handlers as $handler) {
            if ($handler->supports($item->content, $this->transition)) {
                $handler->apply($item->content, $this->transition);

                return;
            }
        }

        throw NoHandler::for($item->content->toString(), $this->transition);
    }
}
