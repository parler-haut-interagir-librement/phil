<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Application\Message;

/**
 * Thanks the donor of a gift by e-mail. It carries the identifier of the gift only: the handler reads the rest.
 */
final readonly class SendThankYou
{
    public function __construct(
        public string $donation,
    ) {
    }
}
