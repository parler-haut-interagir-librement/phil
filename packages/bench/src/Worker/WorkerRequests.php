<?php

declare(strict_types=1);

namespace Phil\Bench\Worker;

use Closure;
use Phil\Bench\Attribute\WorkerMode;
use ReflectionMethod;

/**
 * The requests one process answers in worker mode, for each tenant in turn, with what a worker script does between two of
 * them: the services are reset, then the cycles collected.
 *
 * @internal
 */
final readonly class WorkerRequests
{
    /** How many requests a round of every tenant takes: one without tenants. */
    public int $tenants;

    private ?Closure $reset;

    /**
     * @param array<array-key, mixed> $parameters
     */
    public function __construct(private Closure $subject, private array $parameters, private WorkerMode $mode, object $benchmark)
    {
        $this->tenants = max(1, \count($mode->tenants));
        $this->reset = '' === $mode->reset ? null : new ReflectionMethod($benchmark, $mode->reset)->getClosure($benchmark);
    }

    /**
     * @return int the nanoseconds of the requests alone: a visitor does not wait for what follows the answer
     */
    public function serve(int $requests): int
    {
        $nanoseconds = 0;

        for ($request = 0; $request < $requests; ++$request) {
            $arguments = [$this->parameters, ...\array_slice($this->mode->tenants, $request % $this->tenants, 1)];
            $start = hrtime(true);
            ($this->subject)(...$arguments);
            $nanoseconds += (int) (hrtime(true) - $start);
            $this->reset?->__invoke();
            gc_collect_cycles();
        }

        return $nanoseconds;
    }
}
