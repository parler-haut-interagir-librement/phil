<?php

declare(strict_types=1);

namespace Phil\VirtualQueue\Exception;

use DomainException;
use Phil\VirtualQueue\TicketStatus;

/**
 * A step the ticket or the line cannot take from where it is: serving a ticket that left, calling one already called,
 * putting back a ticket that used its second chances, opening a group in a line without groups.
 */
final class InvalidTransition extends DomainException implements VirtualQueueExceptionInterface
{
    public function __construct(
        string $message,
        public readonly ?TicketStatus $status,
    ) {
        parent::__construct($message);
    }

    public static function because(string $reason, ?TicketStatus $status = null): self
    {
        return new self($reason, $status);
    }
}
