<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Infrastructure\Workflow;

use Phil\CommerceBundle\Application\OrderFreeze;
use Phil\CommerceBundle\Domain\Model\Order;
use Symfony\Component\Workflow\Event\GuardEvent;

/**
 * Closes the `reopen` transition to a frozen order for whoever asks the workflow itself — `workflow_can()` in a
 * template, an automation — rather than `OrderLifecycle`.
 */
final readonly class FrozenOrderGuard
{
    public const string EVENT = 'workflow.phil_commerce_order.guard.reopen';

    public function __construct(
        private OrderFreeze $freeze,
    ) {
    }

    public function __invoke(GuardEvent $event): void
    {
        $order = $event->getSubject();

        if ($order instanceof Order && $this->freeze->isFrozen($order)) {
            $event->setBlocked(true, 'The order is frozen.');
        }
    }
}
