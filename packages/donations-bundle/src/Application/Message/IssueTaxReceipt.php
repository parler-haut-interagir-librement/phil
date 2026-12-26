<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Application\Message;

/**
 * Issues the official tax receipt of a gift, then has it sent. It carries the identifier of the gift only: the handler reads the rest.
 */
final readonly class IssueTaxReceipt
{
    public function __construct(
        public string $donation,
    ) {
    }
}
