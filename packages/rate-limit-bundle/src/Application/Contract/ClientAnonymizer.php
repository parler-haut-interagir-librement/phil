<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Application\Contract;

/**
 * What the client's address becomes in a report of abuse: a network wide enough not to single out a person.
 */
interface ClientAnonymizer
{
    /**
     * @return string|null null when the text is not an address, so that nothing else reaches the log
     */
    public function anonymize(string $address): ?string;
}
