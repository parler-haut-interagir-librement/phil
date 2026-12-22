<?php

declare(strict_types=1);

namespace Phil\Bench\Worker;

use Phil\Bench\Contract\Worker;
use Throwable;

/**
 * Answers the one request of the process IsolatedWorker starts.
 *
 * @internal
 */
final readonly class RequestHandler
{
    public function __construct(private Worker $worker)
    {
    }

    public function handle(Message $request): string
    {
        try {
            return Message::encode($request->has('variant')
                ? ['measurement' => $this->worker->measure($request->object('variant')->variant())]
                : ['variants' => $this->worker->describe($request->string('file'))]);
        } catch (Throwable $throwable) {
            return Message::encode(['error' => \sprintf('%s: %s (%s:%d)', $throwable::class, $throwable->getMessage(), $throwable->getFile(), $throwable->getLine())]);
        }
    }
}
