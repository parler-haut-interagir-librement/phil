<?php

declare(strict_types=1);

namespace Phil\IndexnowBundle\Infrastructure\Event;

use Closure;
use DateInterval;
use DateTimeImmutable;
use Phil\Indexnow\IndexNow;
use Phil\Indexnow\SubmissionResult;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Submits the queued addresses once the work that queued them is over: after the response is sent
 * (`kernel.terminate`), after a console command, and after each message a Messenger worker handles. A visitor never
 * waits for IndexNow, and a burst of pages published by one request makes one submission per host.
 *
 * An empty queue sends nothing; an address the endpoint could not take now stays queued for a later flush of the same
 * process: a minute later, then twice as long after each new failure, up to an hour, so that a worker neither waits for
 * a dead endpoint nor asks a busy one again after every message.
 *
 * Nothing here fails the command or the message whose work is over: what goes wrong is logged.
 */
final class FlushIndexNow
{
    private const int FIRST_WAIT = 60;

    private const int LONGEST_WAIT = 3600;

    private int $wait = self::FIRST_WAIT;

    private ?DateTimeImmutable $notBefore = null;

    /**
     * @param Closure(): ?IndexNow $indexNow the service once something has used it, null before: building it reads the
     *                                       keys, which fails on a missing one though no page was published
     */
    public function __construct(
        private readonly Closure $indexNow,
        private readonly ClockInterface $clock,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function __invoke(): void
    {
        $now = $this->clock->now();

        if ($this->notBefore instanceof DateTimeImmutable && $now < $this->notBefore) {
            return;
        }

        try {
            $results = ($this->indexNow)()?->flush() ?? [];
        } catch (Throwable $throwable) {
            $this->logger?->error('The IndexNow queue could not be submitted: {error}', ['error' => $throwable->getMessage(), 'exception' => $throwable]);
            $this->postpone($now);

            return;
        }

        if (array_any($results, static fn (SubmissionResult $result): bool => $result->outcome->isRetryable())) {
            $this->postpone($now);

            return;
        }

        $this->notBefore = null;
        $this->wait = self::FIRST_WAIT;
    }

    private function postpone(DateTimeImmutable $now): void
    {
        $this->notBefore = $now->add(new DateInterval('PT'.$this->wait.'S'));
        $this->wait = min(2 * $this->wait, self::LONGEST_WAIT);
    }
}
