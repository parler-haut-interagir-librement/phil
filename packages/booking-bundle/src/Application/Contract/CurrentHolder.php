<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Application\Contract;

/**
 * Who is signed in on the page, when the application knows its visitors: their appointments are then theirs, and paid
 * by their packages. Inside another site's frame, browsers send no session cookie: nobody is signed in there.
 */
interface CurrentHolder
{
    /**
     * @return ?string a stable identifier of 1 to 255 bytes, never an email address; null for an unknown visitor
     */
    public function current(): ?string;
}
