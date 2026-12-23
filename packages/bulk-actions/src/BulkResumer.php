<?php

declare(strict_types=1);

namespace Phil\BulkActions;

use DateInterval;
use DateTimeImmutable;
use Phil\BulkActions\Contract\RunDispatcher;
use Phil\BulkActions\Contract\RunStore;
use Phil\BulkActions\Internal\Check;

/**
 * Dispatches again the runs that stopped moving: a run is saved before its message is sent, so a bus that is down, or a
 * worker that dies between two chunks, leaves it without a message. A scheduled task calls it. A run that was only
 * waiting in a long queue gets a second message, which applies nothing twice.
 */
final readonly class BulkResumer
{
    public function __construct(private RunStore $runs, private RunDispatcher $dispatcher)
    {
    }

    /**
     * @param int $idleSeconds how long a run stays without a saved chunk before it is dispatched again
     *
     * @return int how many runs were dispatched
     */
    public function resume(DateTimeImmutable $now, int $idleSeconds = 900, int $limit = 100): int
    {
        Check::between('idleSeconds', $idleSeconds, 60, 604_800);
        Check::between('limit', $limit, 1, 1_000);

        $idle = $this->runs->idle($now->sub(new DateInterval('PT'.$idleSeconds.'S')), $limit);

        foreach ($idle as $run) {
            $this->dispatcher->dispatch($run);
        }

        return \count($idle);
    }
}
