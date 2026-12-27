<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application\Delivery;

use DateInterval;
use Phil\ActivitypubBundle\Domain\Contract\ServerFailureStore;
use Phil\ActivitypubBundle\Domain\ValueObject\ServerFailure;
use Psr\Clock\ClockInterface;

/**
 * Leaves a dead server alone: once no delivery has reached it for some days, one a day is still tried, and the others
 * are dropped without a request. A server that answers, were it by a refusal, is alive.
 */
final readonly class ServerWatch
{
    /**
     * @param int $deadAfterDays from 1
     */
    public function __construct(
        private ServerFailureStore $failures,
        private ClockInterface $clock,
        private int $deadAfterDays = 7,
    ) {
    }

    public function isDead(string $host): bool
    {
        $failure = $this->failures->find($host);
        $now = $this->clock->now();

        return $failure instanceof ServerFailure
            && $failure->since->add(new DateInterval('P'.$this->deadAfterDays.'D')) <= $now
            && $failure->lastTry->add(new DateInterval('PT24H')) > $now;
    }

    public function silent(string $host): void
    {
        $now = $this->clock->now();
        $this->failures->save($host, new ServerFailure($this->failures->find($host)->since ?? $now, $now));
    }

    public function answered(string $host): void
    {
        if ($this->failures->find($host) instanceof ServerFailure) {
            $this->failures->remove($host);
        }
    }
}
