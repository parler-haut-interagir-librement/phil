<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Tests\Fixtures;

use Phil\Ddd\Event\DomainEvent;
use Psr\EventDispatcher\EventDispatcherInterface;
use RuntimeException;

/**
 * Stands for a listener that fails on the events of one account, with a message that quotes an address.
 */
final class FailingDispatcher implements EventDispatcherInterface
{
    /** @var list<DomainEvent> */
    public array $refused = [];

    public function __construct(
        private readonly string $accountId,
    ) {
    }

    public function dispatch(object $event): object
    {
        if ($event instanceof DomainEvent && $this->accountId === (get_object_vars($event)['accountId'] ?? null)) {
            $this->refused[] = $event;

            throw new RuntimeException('No mailbox for ann@example.org.');
        }

        return $event;
    }
}
