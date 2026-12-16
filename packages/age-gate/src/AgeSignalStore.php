<?php

declare(strict_types=1);

namespace Phil\AgeGate;

/**
 * Where the visitor's age signal lives, for no longer than the visit: a session, never the visitor's account. Store
 * what AgeSignal::toArray() writes and read it back with AgeSignal::fromArray().
 */
interface AgeSignalStore
{
    public function load(): ?AgeSignal;

    public function save(AgeSignal $signal): void;
}
