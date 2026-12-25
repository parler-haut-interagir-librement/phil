<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Application;

use DateInterval;
use DateTimeImmutable;
use Phil\CarpoolBundle\Domain\Contract\CarpoolRepository;
use Phil\CarpoolBundle\Domain\Exception\InputRefused;
use Phil\CarpoolBundle\Domain\Exception\NotFound;
use Phil\CarpoolBundle\Domain\Model\CarpoolEvent;
use Phil\CarpoolBundle\Domain\Text;
use Psr\Clock\ClockInterface;

/**
 * The events that have a carpool, and the end of what they keep. Nothing here checks who asks: the application keeps
 * these calls to its organisers.
 */
final readonly class CarpoolEvents
{
    private const int BATCH = 100;

    /**
     * @param int $purgeAfterDays how many days after an event its rides, its requests and its waiting list are deleted
     */
    public function __construct(
        private CarpoolRepository $repository,
        private ClockInterface $clock,
        private int $purgeAfterDays = 14,
    ) {
    }

    /**
     * Opens the carpool of an event under the application's identifier, or changes the event. The rides offered stay as
     * they are: their drivers change their time.
     *
     * @param string $place where the event is, as the pages name it
     *
     * @throws InputRefused
     */
    public function save(string $id, string $name, string $place, string $timezone, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt): CarpoolEvent
    {
        if ($this->repository->event(Text::identifier($id)) instanceof CarpoolEvent) {
            return $this->repository->lock($id, static function (CarpoolEvent $event) use ($name, $place, $timezone, $startsAt, $endsAt): CarpoolEvent {
                $event->revise($name, $place, $timezone, $startsAt, $endsAt);

                return $event;
            });
        }

        $event = new CarpoolEvent($id, $name, $place, $timezone, $startsAt, $endsAt);
        $this->repository->addEvent($event);

        return $event;
    }

    /**
     * @throws NotFound
     */
    public function get(string $id): CarpoolEvent
    {
        return $this->repository->event($id) ?? throw NotFound::of('event');
    }

    /**
     * Deletes the carpool of an event and everything it holds. Nobody is told: cancel the rides first when people count
     * on them.
     */
    public function remove(string $id): bool
    {
        try {
            $this->repository->lock($id, $this->repository->removeEvent(...));
        } catch (NotFound) {
            return false;
        }

        return true;
    }

    /**
     * Deletes the carpool of the events that ended long enough ago.
     *
     * @return list<string> the events purged
     */
    public function purgeEnded(): array
    {
        $before = $this->clock->now()->sub(new DateInterval('P'.$this->purgeAfterDays.'D'));
        $purged = [];

        do {
            $ended = $this->repository->endedBy($before, self::BATCH);
            $done = array_filter($ended, fn (string $id): bool => $this->purge($id, $before));
            array_push($purged, ...$done);
        } while ([] !== $done);

        return $purged;
    }

    private function purge(string $id, DateTimeImmutable $before): bool
    {
        try {
            return $this->repository->lock($id, function (CarpoolEvent $event) use ($before): bool {
                // Its dates may have changed since it was listed.
                if ($event->endsAt() > $before) {
                    return false;
                }

                $this->repository->removeEvent($event);

                return true;
            });
        } catch (NotFound) {
            return false;
        }
    }
}
