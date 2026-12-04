<?php

declare(strict_types=1);

namespace Phil\QrAttendance\Ticket;

/**
 * The signed tickets withdrawn before they close: refunded, transferred, reported stolen. A signature stays valid until
 * the ticket closes, so a withdrawn ticket is refused only by a list the verifier reads; the application keeps it, and
 * sends it to the devices that check offline.
 */
interface RevocationListInterface
{
    public function isRevoked(string $credentialId): bool;
}
