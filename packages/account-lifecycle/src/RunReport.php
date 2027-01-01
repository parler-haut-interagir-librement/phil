<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle;

/**
 * What a run did, for a log line or an alert: the accounts looked at, the count of each action, and the accounts whose
 * action failed — to be replayed by the next run.
 */
final readonly class RunReport
{
    /**
     * @param array<value-of<Action>, int> $actions
     * @param array<string, string>        $failures    the failure of each account, by identifier
     * @param array<string, string>        $undelivered the class of the error of a listener, by identifier of the
     *                                                  account: its action was done and counted, and is not replayed
     */
    public function __construct(
        public int $examined,
        public array $actions,
        public array $failures,
        public bool $complete,
        public array $undelivered = [],
    ) {
    }

    public function count(Action $action): int
    {
        return $this->actions[$action->value] ?? 0;
    }

    public function hasFailures(): bool
    {
        return [] !== $this->failures;
    }

    public function hasUndelivered(): bool
    {
        return [] !== $this->undelivered;
    }
}
