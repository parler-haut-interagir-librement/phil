<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Application;

use Phil\InboundMailBundle\Domain\Reason;

/**
 * The checks of one message as they are made: the reasons it fails, each once, in the order found, and whether one of
 * them rejects it.
 *
 * @internal
 */
final class Screening
{
    /**
     * @var array<string, Reason>
     */
    private array $reasons = [];

    private bool $rejected = false;

    /**
     * Records the action a check takes: nothing when it accepts, its reason otherwise.
     */
    public function add(Action $action, Reason $reason): void
    {
        if (Action::Accept === $action) {
            return;
        }

        $this->reasons[$reason->value] = $reason;
        $this->rejected = $this->rejected || Action::Reject === $action;
    }

    public function rejected(): bool
    {
        return $this->rejected;
    }

    /**
     * @return list<Reason>
     */
    public function reasons(): array
    {
        return array_values($this->reasons);
    }
}
