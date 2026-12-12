<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Application;

use Phil\LiveStreamBundle\Application\Contract\LiveStatus;
use Phil\LiveStreamBundle\Domain\Model\LiveStream;
use Phil\LiveStreamBundle\Domain\StreamPhase;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Asks the platform whether a stream is on the air, records the answer, and dispatches `StreamWentLive` or
 * `StreamEnded` when the phase changes, for the application to announce the stream and to keep it. Run from a
 * scheduled task, every minute around the announced start.
 */
final readonly class StatusRefresher
{
    public function __construct(
        private LiveStatus $status,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    public function refresh(LiveStream $stream): StreamPhase
    {
        $online = $this->status->isLive($stream->channel);

        if (null !== $online) {
            $event = $stream->recordStatus($online, $this->clock->now());

            if (null !== $event) {
                $this->events?->dispatch($event);
            }
        }

        return $stream->phase();
    }
}
