<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application\Contract;

/**
 * Who is giving feedback: the identifier the `AttendeeDirectory` knows them by, `null` for a visitor nobody knows.
 */
interface AttendeeIdentity
{
    public function current(): ?string;
}
