<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Domain;

/**
 * A raw message handed to the store: its key, whether it is new or the store already kept one under that key, and
 * whether that one was processed already. A message kept but not processed — its handler failed, its worker stopped —
 * is to process again when it comes back.
 */
final readonly class Kept
{
    public function __construct(
        public string $key,
        public bool $new,
        public bool $processed = false,
    ) {
    }
}
