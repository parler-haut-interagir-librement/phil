<?php

declare(strict_types=1);

namespace Phil\OrganizationsBundle\Application;

use Closure;
use Phil\OrganizationsBundle\Application\Contract\AccessPublisher;
use Phil\OrganizationsBundle\Application\Contract\OrganizationStore;
use Phil\OrganizationsBundle\Domain\ValueObject\MemberId;
use Psr\EventDispatcher\EventDispatcherInterface;
use Throwable;

/**
 * Runs a change in one transaction of the store, publishes it to the access model before the commit, and dispatches its
 * events once the transaction is committed: a listener never hears of a change that was rolled back. When the
 * application wraps the call in a transaction of its own on the same connection, the events are dispatched when the
 * bundle's part returns.
 *
 * Every event is dispatched even when a listener of an earlier one throws; the first error is then thrown again, the
 * change being committed.
 */
final readonly class UnitOfWork
{
    public function __construct(
        private OrganizationStore $store,
        private ?EventDispatcherInterface $events = null,
        private ?AccessPublisher $access = null,
    ) {
    }

    /**
     * @template T
     *
     * @param Closure(EventRecorder): T $work
     * @param MemberId|null             $erased the member the change erases, whose rights go in every tenant
     *
     * @return T
     */
    public function run(Closure $work, ?MemberId $erased = null): mixed
    {
        $recorder = new EventRecorder();
        $result = $this->store->transactional(function () use ($work, $recorder, $erased): mixed {
            $result = $work($recorder);

            if ($erased instanceof MemberId) {
                $this->access?->erase($erased, $recorder->events());
            } else {
                $this->access?->publish($recorder->events());
            }

            return $result;
        });
        $failure = null;

        foreach ($recorder->events() as $event) {
            try {
                $this->events?->dispatch($event);
            } catch (Throwable $throwable) {
                $failure ??= $throwable;
            }
        }

        if ($failure instanceof Throwable) {
            throw $failure;
        }

        return $result;
    }
}
