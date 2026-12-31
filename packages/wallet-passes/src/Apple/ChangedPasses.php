<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Apple;

/**
 * The passes of a device that changed, and the tag the phone gives back next time to ask only for what follows.
 */
final readonly class ChangedPasses
{
    /**
     * @param non-empty-list<string> $serials
     */
    public function __construct(
        public array $serials,
        public string $tag,
    ) {
    }
}
