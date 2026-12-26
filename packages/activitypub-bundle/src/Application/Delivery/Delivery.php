<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application\Delivery;

use Phil\ActivitypubBundle\Domain\ValueObject\Address;

/**
 * An activity to deliver to one inbox. It names the actor that signs rather than holding its key, so that a queue
 * that keeps it on disk never keeps a private key.
 */
final readonly class Delivery
{
    public function __construct(
        public Address $inbox,
        public Address $actor,
        public string $body,
    ) {
    }
}
