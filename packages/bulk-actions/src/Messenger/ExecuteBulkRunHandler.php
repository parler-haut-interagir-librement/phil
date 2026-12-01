<?php

declare(strict_types=1);

namespace Phil\BulkActions\Messenger;

use Phil\BulkActions\BulkExecutor;
use Phil\BulkActions\Contract\RunDispatcher;
use Phil\BulkActions\Run\RunId;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\Clock;

/**
 * Handles an ExecuteBulkRun: executes one chunk, then asks for the next one while the run has more to do. A message
 * delivered twice finds the chunk's items handled already, or the run over, and changes nothing more. The chunk is
 * dated by the clock given, or by `Clock::get()` without one.
 */
final readonly class ExecuteBulkRunHandler
{
    public function __construct(
        private BulkExecutor $executor,
        private RunDispatcher $dispatcher,
        private ?ClockInterface $clock = null,
    ) {
    }

    public function __invoke(ExecuteBulkRun $message): void
    {
        $run = RunId::fromString($message->run);

        if ($this->executor->execute($run, ($this->clock ?? Clock::get())->now())) {
            $this->dispatcher->dispatch($run);
        }
    }
}
