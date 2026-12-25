<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Infrastructure\Move;

/**
 * A request to stop a move, made from a signal handler while `TenantMover` works. Until the new placement is recorded,
 * the move is rolled back; from then on it is finished, since the tenant lives in the target.
 */
final class MoveStop
{
    private ?int $signal = null;

    /**
     * @param int $signal the signal that asked for the stop, kept from the first request
     */
    public function request(int $signal): void
    {
        $this->signal ??= $signal;
    }

    /**
     * The signal of the first request, or `null` before any.
     */
    public function signal(): ?int
    {
        return $this->signal;
    }
}
