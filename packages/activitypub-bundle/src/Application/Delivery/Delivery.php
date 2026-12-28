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
    /**
     * @param non-empty-list<string> $servers the hosts of the actors it is for, any of which may be blocked before it leaves
     */
    public function __construct(
        public Address $inbox,
        public Address $actor,
        public string $body,
        public array $servers,
    ) {
    }
}
