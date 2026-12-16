<?php

declare(strict_types=1);

namespace Phil\AgeGate;

/**
 * A store that lives as long as the object: for tests, and for a process that serves a single visit.
 */
final class InMemoryAgeSignalStore implements AgeSignalStore
{
    private ?AgeSignal $signal = null;

    public function load(): ?AgeSignal
    {
        return $this->signal;
    }

    public function save(AgeSignal $signal): void
    {
        $this->signal = $signal;
    }
}
