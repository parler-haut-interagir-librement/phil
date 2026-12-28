<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Messenger;

/**
 * The message of one delivery, in plain text so that any serializer carries it. It names the actor that signs and never
 * holds its key.
 */
final readonly class DeliverActivity
{
    /**
     * @param non-empty-list<string> $servers the hosts of the actors it is for
     * @param int                    $tries   how many times the delivery was tried already
     */
    public function __construct(
        public string $inbox,
        public string $actor,
        public string $body,
        public array $servers,
        public int $tries = 0,
    ) {
    }
}
