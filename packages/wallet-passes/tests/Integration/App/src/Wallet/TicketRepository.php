<?php

declare(strict_types=1);

namespace App\Wallet;

final class TicketRepository
{
    /** @var array<string, Ticket> */
    public array $tickets = [];

    public function find(string $serial): ?Ticket
    {
        return $this->tickets[$serial] ?? null;
    }
}
