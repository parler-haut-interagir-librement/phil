<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Apple;

/**
 * What became of the notifications of one pass.
 */
final readonly class NotifiedDevices
{
    /**
     * @param list<string> $toRetry the push tokens to send to again later
     */
    public function __construct(
        public int $accepted,
        public int $forgotten,
        public int $refused,
        public array $toRetry,
    ) {
    }
}
