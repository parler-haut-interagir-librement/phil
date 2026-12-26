<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Application\Message;

/**
 * Tells the person the donor named of a gift made in someone's name. It carries the identifier of the gift only: the handler reads the rest.
 */
final readonly class SendTributeNotice
{
    public function __construct(
        public string $donation,
    ) {
    }
}
