<?php

declare(strict_types=1);

namespace Phil\AiBundle\Application;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;
use Symfony\Component\Semaphore\Exception\ExceptionInterface;
use Symfony\Component\Semaphore\Exception\SemaphoreExpiredException;
use Symfony\Component\Semaphore\SemaphoreInterface;

/**
 * A place among the tasks running at once, renewed while the task's stream goes on.
 *
 * @internal
 */
final class RunningPlace
{
    private bool $lost = false;

    private float $renewedAt;

    public function __construct(
        private readonly SemaphoreInterface $semaphore,
        private readonly ClockInterface $clock,
        private readonly float $ttl,
    ) {
        $this->renewedAt = $this->seconds($clock->now());
    }

    /**
     * Renews the place once a third of its time to live has passed, which leaves two more tries when the store does
     * not answer. It never throws: the answer being read is already paid for.
     */
    public function keep(): void
    {
        $now = $this->seconds($this->clock->now());

        if ($this->lost || $now - $this->renewedAt < $this->ttl / 3) {
            return;
        }

        $this->renewedAt = $now;

        try {
            $this->semaphore->refresh();
        } catch (ExceptionInterface $exception) {
            // A store that did not answer is asked again after the next third; a place lost never comes back.
            $this->lost = $exception instanceof SemaphoreExpiredException;
        }
    }

    public function release(): void
    {
        $this->semaphore->release();
    }

    private function seconds(DateTimeImmutable $at): float
    {
        return (float) $at->format('U.u');
    }
}
